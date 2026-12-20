<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Pricing\Application\PriceResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public Digikala-style marketplace home page (contract Appendix 2 clause 2).
 *
 * Read-only presentation controller: delegates pricing strictly to PriceResolver so guests
 * only ever see consumer prices and never leak partner tiers (ADR-0011).
 */
final class HomeController
{
    public function __construct(
        private readonly PriceResolver $prices,
        private readonly StockService $stock,
    ) {}

    public function __invoke(Request $request): View
    {
        $level = $this->prices->roleFor($request);

        if (! Schema::hasTable('cat_categories') || ! Schema::hasTable('cat_products')) {
            return view('welcome', [
                'categories' => collect(),
                'specialOffers' => collect(),
                'hasRealDiscounts' => false,
                'bestSellers' => collect(),
                'newestProducts' => collect(),
                'prices' => [],
                'stock' => [],
                'level' => $level,
            ]);
        }

        $categories = Category::query()
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->withCount(['products' => fn ($q) => $q->where('status', Product::STATUS_PUBLISHED)])
            ->orderBy('sort_order')
            ->limit(10)
            ->get();

        $discountedIds = $this->discountedProductIds($level, 8);
        $hasRealDiscounts = $discountedIds !== [];

        $specialOffers = $hasRealDiscounts
            ? Product::query()
                ->published()
                ->whereIn('id', $discountedIds)
                ->with(['brand', 'media'])
                ->limit(8)
                ->get()
            : Product::query()
                ->published()
                ->with(['brand', 'media'])
                ->orderBy('id')
                ->limit(8)
                ->get();

        $bestSellers = Product::query()
            ->published()
            ->with(['brand', 'media'])
            ->orderByDesc('rating_count')
            ->orderByDesc('rating_avg')
            ->orderBy('id')
            ->limit(8)
            ->get();

        $newestProducts = Product::query()
            ->published()
            ->with(['brand', 'media'])
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        /** @var Collection<int, Product> $allProducts */
        $allProducts = $specialOffers
            ->concat($bestSellers)
            ->concat($newestProducts)
            ->unique('id')
            ->values();

        $productIds = $allProducts->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        return view('welcome', [
            'categories' => $categories,
            'specialOffers' => $specialOffers,
            'hasRealDiscounts' => $hasRealDiscounts,
            'bestSellers' => $bestSellers,
            'newestProducts' => $newestProducts,
            'prices' => $this->prices->forMany($allProducts, $level),
            'stock' => $this->stock->availableByProduct($productIds),
            'level' => $level,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function discountedProductIds(RoleCode $level, int $limit): array
    {
        if (! Schema::hasTable('pri_product_prices')) {
            return [];
        }

        return DB::table('pri_product_prices')
            ->where('role_code', $level->value)
            ->where('discount_percent', '>', 0)
            ->orderByDesc('discount_percent')
            ->limit($limit)
            ->pluck('product_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }
}
