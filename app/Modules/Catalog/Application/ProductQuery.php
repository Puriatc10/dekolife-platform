<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Pricing\Application\PriceResolver;
use App\Shared\PersianText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The storefront listing query (REQ-CAT-002, REQ-CAT-014).
 *
 * Every filter is applied in SQL before pagination, and every price predicate is evaluated on
 * the *viewer's* resolved price — `COALESCE(level_price, default_price)` — never on another
 * level's amount (ADR-0011). Sorting by price sorts by the price the viewer will actually see,
 * which is why the same URL can order differently for a store and a consumer.
 *
 * Attribute filters are one EXISTS per active filter, each hitting the composite index from
 * ADR-0010. Five filters therefore mean five index lookups, not a full scan.
 */
final class ProductQuery
{
    /** @var array<int, string> */
    private const SORTS = ['newest', 'price_asc', 'price_desc', 'rating', 'popular'];

    public function __construct(private readonly PriceResolver $prices) {}

    /**
     * @param  array{q?: string|null, category?: Category|null, brands?: array<int, string>, price_min?: int|null, price_max?: int|null, in_stock?: bool|null, discounted?: bool|null, rating_min?: float|null, attributes?: array<string, mixed>, sort?: string|null}  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(array $filters, RoleCode $level, int $perPage = 12): LengthAwarePaginator
    {
        $query = $this->baseQuery($filters, $level);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * The unfiltered-by-brand count per brand for the current filter set — the "counts update
     * with each filter" line of REQ-CAT-002, in one grouped query.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, int> brand slug => count
     */
    public function brandFacets(array $filters, RoleCode $level): array
    {
        $withoutBrand = $filters;
        unset($withoutBrand['brands']);

        $query = $this->baseQuery($withoutBrand, $level);

        // A facet is an aggregate: drop the row columns (and their ORDER BY) the listing sets,
        // or ONLY_FULL_GROUP_BY rejects the query.
        $query->getQuery()->columns = null;
        $query->reorder();

        return $query
            ->join('cat_brands as facet_brands', 'facet_brands.id', '=', 'cat_products.brand_id')
            ->selectRaw('facet_brands.slug as slug, count(*) as aggregate')
            ->groupBy('facet_brands.slug')
            ->pluck('aggregate', 'slug')
            ->map(static fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    private function baseQuery(array $filters, RoleCode $level): Builder
    {
        $default = $this->prices->defaultRole();

        $query = Product::query()
            ->published()
            ->with(['category', 'brand', 'media'])
            ->select('cat_products.*')
            ->leftJoinSub($this->priceRows($level->value), 'viewer_price', 'viewer_price.product_id', '=', 'cat_products.id')
            ->leftJoinSub($this->priceRows($default->value), 'default_price', 'default_price.product_id', '=', 'cat_products.id');

        $query->addSelect([
            DB::raw('COALESCE(viewer_price.amount, default_price.amount) as resolved_amount'),
            DB::raw('COALESCE(viewer_price.discount_percent, default_price.discount_percent, 0) as resolved_discount'),
        ]);

        $category = $filters['category'] ?? null;

        if ($category instanceof Category) {
            // The subtree, not just the node: a parent category page lists its children's
            // products (REQ-CAT-002 on a category page).
            $query->whereIn(
                'cat_products.category_id',
                Category::query()->select('id')->where('path', 'like', $category->path.'%'),
            );
        }

        $brands = array_values(array_filter((array) ($filters['brands'] ?? []), static fn ($slug): bool => is_string($slug) && $slug !== ''));

        if ($brands !== []) {
            $query->whereIn(
                'cat_products.brand_id',
                Brand::query()->select('id')->whereIn('slug', $brands),
            );
        }

        $search = PersianText::normalize((string) ($filters['q'] ?? ''));

        if ($search !== '') {
            // Both sides are folded through PersianText: the column at write time (Product's
            // saving hook), the term here. Matching on the raw name would miss the Arabic
            // keyboard forms and every ZWNJ the catalogue itself contains.
            $query->where('cat_products.search_text', 'like', '%'.self::escapeLike($search).'%');
        }

        if (($filters['price_min'] ?? null) !== null) {
            $query->whereRaw('COALESCE(viewer_price.amount, default_price.amount) >= ?', [(int) $filters['price_min']]);
        }

        if (($filters['price_max'] ?? null) !== null) {
            $query->whereRaw('COALESCE(viewer_price.amount, default_price.amount) <= ?', [(int) $filters['price_max']]);
        }

        if (($filters['discounted'] ?? null) === true) {
            $query->whereRaw('COALESCE(viewer_price.discount_percent, default_price.discount_percent, 0) > 0');
        }

        if (($filters['in_stock'] ?? null) === true) {
            // Available = on_hand − reserved, summed across warehouses (REQ-CAT-014).
            $query->whereRaw(
                '(SELECT COALESCE(SUM(stock.on_hand) - SUM(stock.reserved), 0)
                    FROM stk_stock_items stock
                   WHERE stock.product_id = cat_products.id) > 0',
            );
        }

        if (($filters['rating_min'] ?? null) !== null) {
            $query->where('cat_products.rating_avg', '>=', (float) $filters['rating_min']);
        }

        $this->applyAttributeFilters($query, (array) ($filters['attributes'] ?? []), $category);

        $this->applySort($query, (string) ($filters['sort'] ?? 'newest'));

        return $query;
    }

    /**
     * One EXISTS per submitted attribute; the definition decides which typed column is compared
     * (ADR-0010), so a numeric range never compares against text and vice versa.
     *
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $submitted  code => string|array
     */
    private function applyAttributeFilters(Builder $query, array $submitted, ?Category $category): void
    {
        if ($submitted === []) {
            return;
        }

        $definitions = Attribute::query()
            ->when(
                $category instanceof Category,
                fn ($q) => $q->whereIn('category_id', Category::query()->select('id')->where('path', 'like', $category->path.'%')),
            )
            ->whereIn('code', array_keys($submitted))
            ->get()
            ->keyBy('code');

        foreach ($submitted as $code => $raw) {
            $attribute = $definitions->get($code);

            if ($attribute === null || $raw === null || $raw === '' || $raw === []) {
                continue;
            }

            $query->whereExists(function ($exists) use ($attribute, $raw): void {
                $exists->selectRaw('1')
                    ->from('cat_product_attribute_values as av')
                    ->whereColumn('av.product_id', 'cat_products.id')
                    ->where('av.attribute_id', $attribute->getKey());

                if ($attribute->type === Attribute::TYPE_NUMBER) {
                    if (is_array($raw)) {
                        $min = $raw['min'] ?? null;
                        $max = $raw['max'] ?? null;

                        if ($min !== null && $min !== '') {
                            $exists->where('av.value_num', '>=', (float) $min);
                        }

                        if ($max !== null && $max !== '') {
                            $exists->where('av.value_num', '<=', (float) $max);
                        }
                    } else {
                        $exists->where('av.value_num', (float) $raw);
                    }

                    return;
                }

                if ($attribute->type === Attribute::TYPE_BOOLEAN) {
                    $exists->where('av.value_bool', filter_var($raw, FILTER_VALIDATE_BOOLEAN));

                    return;
                }

                is_array($raw)
                    ? $exists->whereIn('av.value_text', array_values(array_map('strval', $raw)))
                    : $exists->where('av.value_text', (string) $raw);
            });
        }
    }

    /** @param  Builder<Product>  $query */
    private function applySort(Builder $query, string $sort): void
    {
        if (! in_array($sort, self::SORTS, true)) {
            $sort = 'newest';
        }

        match ($sort) {
            'price_asc' => $query->orderByRaw('COALESCE(viewer_price.amount, default_price.amount) IS NULL')
                ->orderByRaw('COALESCE(viewer_price.amount, default_price.amount) asc'),
            'price_desc' => $query->orderByRaw('COALESCE(viewer_price.amount, default_price.amount) IS NULL')
                ->orderByRaw('COALESCE(viewer_price.amount, default_price.amount) desc'),
            'rating' => $query->orderByDesc('cat_products.rating_avg')->orderByDesc('cat_products.rating_count'),
            'popular' => $query->orderByDesc('cat_products.rating_count')->orderByDesc('cat_products.id'),
            default => $query->orderByDesc('cat_products.published_at')->orderByDesc('cat_products.id'),
        };
    }

    /** Escape the LIKE wildcards, so a submitted % or _ is matched literally. */
    private static function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    private function priceRows(string $roleCode): \Illuminate\Database\Query\Builder
    {
        return DB::table('pri_product_prices')
            ->select('product_id', 'amount', 'discount_percent')
            ->where('role_code', $roleCode);
    }

    /** @return array<int, string> */
    public static function sortOptions(): array
    {
        return self::SORTS;
    }
}
