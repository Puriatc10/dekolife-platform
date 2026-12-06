<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Public;

use App\Modules\Catalog\Application\ListingFilters;
use App\Modules\Catalog\Application\ProductQuery;
use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Pricing\Application\PriceResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The public storefront: category listing, product page and the compare entry points
 * (REQ-CAT-002, REQ-CAT-004, REQ-CAT-007).
 *
 * Prices are resolved for the viewer's active role exactly once per request and handed to the
 * view as a map keyed by product id; the view never sees a price list (ADR-0011). Stock comes
 * from Inventory in one grouped query for the same reason: no N+1 on a 12-card page.
 */
final class CatalogController
{
    public function __construct(
        private readonly ProductQuery $query,
        private readonly PriceResolver $prices,
        private readonly StockService $stock,
    ) {}

    /** GET /catalog — filters: q, category, brand[], price, stock, rating, discount, sort. */
    public function index(Request $request): View
    {
        return $this->listing($request, null);
    }

    /** GET /catalog/{slug} — a category page, with a redirect for a renamed slug. */
    public function category(Request $request, string $slug): View|RedirectResponse
    {
        $category = Category::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if ($category === null) {
            $previous = DB::table('cat_category_slug_history')->where('slug', $slug)->value('category_id');

            if ($previous === null) {
                abort(404);
            }

            $current = Category::query()->findOrFail((int) $previous);

            return redirect()->route('catalog.category', $current->slug);
        }

        return $this->listing($request, $category);
    }

    /** GET /products/{slug} — gallery, specs, attributes, the viewer's price. */
    public function show(Request $request, string $slug): View
    {
        $level = $this->prices->roleFor($request);

        $product = Product::query()
            ->published()
            ->where('slug', $slug)
            ->with(['category', 'brand', 'media', 'specs', 'variants'])
            ->firstOrFail();

        $attributeValues = $product->attributeValues()->with('attribute')->get();

        $related = Product::query()
            ->published()
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->getKey())
            ->with(['media', 'brand'])
            ->orderByDesc('rating_count')
            ->limit(4)
            ->get();

        return view('catalog::public.show', [
            'product' => $product,
            'attributeValues' => $attributeValues,
            'price' => $this->prices->for($product, $level),
            'available' => $this->stock->availableFor((int) $product->getKey()),
            'related' => $related,
            'relatedPrices' => $this->prices->forMany($related, $level),
            'level' => $level,
            'compareIds' => ListingFilters::compareIds($request),
        ]);
    }

    /** GET /compare?ids[]=1&ids[]=2 — up to five products aligned on their shared attributes. */
    public function compare(Request $request): View
    {
        $ids = ListingFilters::compareIds($request);

        if (count($ids) > 5) {
            abort(422, 'حداکثر پنج محصول را می‌توان مقایسه کرد.');
        }

        $level = $this->prices->roleFor($request);

        $products = Product::query()
            ->published()
            ->whereIn('id', $ids)
            ->with(['media', 'brand', 'category', 'attributeValues.attribute'])
            ->get()
            ->sortBy(fn (Product $product): int => (int) array_search($product->getKey(), $ids, true))
            ->values();

        return view('catalog::public.compare', [
            'products' => $products,
            'prices' => $this->prices->forMany($products, $level),
            'sharedAttributes' => $this->sharedAttributes($products),
            'level' => $level,
        ]);
    }

    private function listing(Request $request, ?Category $category): View
    {
        $level = $this->prices->roleFor($request);
        $filters = ListingFilters::fromRequest($request, $category);

        $products = $this->query->paginate($filters, $level, 12);

        $ids = array_map(static fn (Product $product): int => (int) $product->getKey(), $products->items());

        return view('catalog::public.index', [
            'category' => $category,
            'categories' => Category::query()
                ->where('is_active', true)
                ->whereNull('parent_id')
                ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->with('children')])
                ->orderBy('sort_order')
                ->get(),
            'products' => $products,
            'prices' => $this->prices->forMany($products->items(), $level),
            'stock' => $this->stock->availableByProduct($ids),
            'brands' => Brand::query()->where('is_active', true)->orderBy('name_fa')->get(),
            'facets' => $this->query->brandFacets($filters, $level),
            'attributes' => $category === null
                ? collect()
                : $category->attributes()->where('is_filterable', true)->get(),
            'filters' => $filters,
            'level' => $level,
            'compareIds' => ListingFilters::compareIds($request),
        ]);
    }

    /**
     * Attributes present on *every* compared product, in definition order. A missing value on
     * one product renders as an empty cell, never as a shifted row (REQ-CAT-007 acceptance 3).
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Attribute>
     */
    private function sharedAttributes(Collection $products): Collection
    {
        if ($products->isEmpty()) {
            return new Collection;
        }

        $common = null;

        foreach ($products as $product) {
            $ids = $product->attributeValues->pluck('attribute_id')->all();
            $common = $common === null ? $ids : array_values(array_intersect($common, $ids));
        }

        return Attribute::query()
            ->whereIn('id', $common ?? [])
            ->orderBy('sort_order')
            ->get();
    }
}
