<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Application\ProductImageService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductMedia;
use App\Modules\Catalog\Http\Requests\ProductImageRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Product gallery endpoints shared by the supplier and admin panels.
 *
 * Ownership: a supplier route resolves the product strictly by `supplier_id` before anything
 * happens, so another supplier's product id is a 404 (never 403, which confirms the id
 * exists). Admin routes manage every product. A media id that does not belong to the product
 * in the URL is also a 404. The upload route is rate-limited (`throttle:product-media`).
 */
final class ProductMediaController
{
    public function __construct(private readonly ProductImageService $images) {}

    public function store(ProductImageRequest $request, Product $product): RedirectResponse
    {
        $this->assertCanManage($request, $product);

        $files = array_values((array) $request->file('images', []));
        $alts = array_values((array) $request->input('alts', []));

        $this->images->storeMany($product, $files, $alts);

        return back()->with('status', 'تصویر(ها) با موفقیت بارگذاری شد.');
    }

    public function destroy(Request $request, Product $product, ProductMedia $media): RedirectResponse
    {
        $this->assertCanManage($request, $product);

        $owned = $product->media()->whereKey($media->getKey())->firstOrFail();

        if ($owned->type !== ProductMedia::TYPE_IMAGE) {
            abort(404);
        }

        $this->images->delete($owned);

        return back()->with('status', 'تصویر حذف شد.');
    }

    public function cover(Request $request, Product $product, ProductMedia $media): RedirectResponse
    {
        $this->assertCanManage($request, $product);

        $owned = $product->media()->whereKey($media->getKey())->firstOrFail();

        if ($owned->type !== ProductMedia::TYPE_IMAGE) {
            abort(404);
        }

        $this->images->setCover($product, $owned);

        return back()->with('status', 'تصویر کاور انتخاب شد.');
    }

    private function assertCanManage(Request $request, Product $product): void
    {
        if (! $request->routeIs('supplier.*')) {
            return;
        }

        abort_unless($product->supplier_id === $request->user()?->getKey(), 404);
    }
}
