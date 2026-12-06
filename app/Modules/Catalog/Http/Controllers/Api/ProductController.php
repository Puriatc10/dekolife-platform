<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Api;

use App\Modules\Catalog\Application\ListingFilters;
use App\Modules\Catalog\Application\ProductQuery;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Pricing\Application\PriceResolver;
use App\Modules\Pricing\Application\ResolvedPrice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only catalog for the mobile client (پیوست ۱: the same catalog through the API).
 *
 * The payload carries exactly one price — the one `PriceResolver::roleFor()` allowed for this
 * caller (ADR-0011). There is no `prices` map in the JSON, so a partner amount cannot leak even
 * if a client asks the wrong question: it was never selected from the database.
 */
final class ProductController
{
    public function __construct(
        private readonly ProductQuery $query,
        private readonly PriceResolver $prices,
        private readonly StockService $stock,
    ) {}

    /** GET /api/v1/catalog/products */
    public function index(Request $request): JsonResponse
    {
        $level = $this->prices->roleFor($request);
        $category = $this->categoryFrom($request);

        $filters = ListingFilters::fromRequest($request, $category);
        $products = $this->query->paginate($filters, $level, 20);

        $prices = $this->prices->forMany($products->items(), $level);
        $stockByProduct = $this->stock->availableByProduct(array_map(
            static fn (Product $product): int => (int) $product->getKey(),
            $products->items(),
        ));

        return response()->json([
            'data' => array_map(
                fn (Product $product): array => $this->present(
                    $product,
                    $prices[(int) $product->getKey()] ?? null,
                    $stockByProduct[(int) $product->getKey()] ?? 0,
                ),
                $products->items(),
            ),
            'meta' => [
                'current_page' => $products->currentPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'last_page' => $products->lastPage(),
            ],
            'price_level' => $level->value,
        ]);
    }

    /** GET /api/v1/catalog/products/{slug} */
    public function show(Request $request, string $slug): JsonResponse
    {
        $level = $this->prices->roleFor($request);

        $product = Product::query()
            ->published()
            ->where('slug', $slug)
            ->with(['category', 'brand', 'media', 'specs', 'attributeValues.attribute'])
            ->firstOrFail();

        return response()->json([
            'data' => $this->present(
                $product,
                $this->prices->for($product, $level),
                $this->stock->availableFor((int) $product->getKey()),
                detailed: true,
            ),
            'price_level' => $level->value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Product $product, ?ResolvedPrice $price, int $available, bool $detailed = false): array
    {
        $payload = [
            'id' => $product->getKey(),
            'sku' => $product->sku,
            'slug' => $product->slug,
            'name' => $product->name,
            'short_description' => $product->short_description,
            'brand' => $product->brand === null ? null : ['slug' => $product->brand->slug, 'name' => $product->brand->name_fa],
            'category' => ['slug' => $product->category->slug, 'name' => $product->category->name_fa],
            'price' => $price?->toArray(),
            'stock' => ['available' => $available, 'in_stock' => $available > 0],
            'rating' => ['average' => (float) $product->rating_avg, 'count' => (int) $product->rating_count],
            'media' => $product->media->map(static fn ($media): array => [
                'type' => $media->type,
                'url' => $media->url,
                'poster_url' => $media->poster_url,
                'alt' => $media->alt,
            ])->all(),
        ];

        if (! $detailed) {
            return $payload;
        }

        $payload['description'] = $product->description;
        $payload['specs'] = $product->specs->map(static fn ($spec): array => [
            'label' => $spec->label,
            'value' => $spec->value,
        ])->all();
        $payload['attributes'] = $product->attributeValues
            ->mapWithKeys(static fn ($value): array => [$value->attribute->code => [
                'label' => $value->attribute->label_fa,
                'value' => $value->display(),
            ]])
            ->all();

        return $payload;
    }

    private function categoryFrom(Request $request): ?Category
    {
        $slug = trim((string) $request->query('category', ''));

        if ($slug === '') {
            return null;
        }

        return Category::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
    }
}
