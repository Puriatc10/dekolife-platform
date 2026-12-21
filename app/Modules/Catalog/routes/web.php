<?php

declare(strict_types=1);

use App\Modules\Catalog\Http\Controllers\Admin\BrandController as AdminBrandController;
use App\Modules\Catalog\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Modules\Catalog\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Modules\Catalog\Http\Controllers\ProductMediaController;
use App\Modules\Catalog\Http\Controllers\Public\CatalogController;
use App\Modules\Catalog\Http\Controllers\Supplier\ProductController as SupplierProductController;
use App\Modules\Catalog\Http\Controllers\Supplier\StockController as SupplierStockController;
use Illuminate\Support\Facades\Route;

/*
 * Catalog routes, in three surfaces:
 *
 * 1. public storefront — no auth, price resolved for the viewer's active role (guest = consumer);
 * 2. supplier panel  — active role must be supplier, and every product lookup is owner-scoped;
 * 3. admin panel     — the existing admin gate (role, forced password change, 2FA).
 */

Route::middleware(['web'])->group(function (): void {
    Route::get('catalog', [CatalogController::class, 'index'])->name('catalog.index');
    Route::get('catalog/{slug}', [CatalogController::class, 'category'])->name('catalog.category');
    Route::get('products/{slug}', [CatalogController::class, 'show'])->name('catalog.product');
    Route::get('compare', [CatalogController::class, 'compare'])->name('catalog.compare');
});

Route::middleware(['web', 'auth', 'password.changed', 'active-role:supplier'])
    ->prefix('supplier/products')
    ->name('supplier.products.')
    ->group(function (): void {
        Route::get('/', [SupplierProductController::class, 'index'])->name('index');
        Route::get('create', [SupplierProductController::class, 'create'])->name('create');
        Route::post('/', [SupplierProductController::class, 'store'])->middleware('throttle:product-media')->name('store');
        Route::get('{product}/edit', [SupplierProductController::class, 'edit'])->name('edit');
        Route::patch('{product}', [SupplierProductController::class, 'update'])->name('update');
        Route::delete('{product}', [SupplierProductController::class, 'destroy'])->name('destroy');
        Route::post('{product}/stock', [SupplierStockController::class, 'update'])->name('stock');

        Route::post('{product}/media', [ProductMediaController::class, 'store'])
            ->middleware('throttle:product-media')->name('media.store');
        Route::delete('{product}/media/{media}', [ProductMediaController::class, 'destroy'])->name('media.destroy');
        Route::post('{product}/media/{media}/cover', [ProductMediaController::class, 'cover'])->name('media.cover');
    });

Route::middleware(['web', 'auth', 'password.changed', 'active-role:admin', 'admin.2fa'])
    ->prefix('admin/catalog')
    ->name('admin.catalog.')
    ->group(function (): void {
        Route::get('categories', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::get('categories/{category}/edit', [AdminCategoryController::class, 'edit'])->name('categories.edit');
        Route::patch('categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');

        Route::post('categories/{category}/attributes', [AdminCategoryController::class, 'storeAttribute'])->name('attributes.store');
        Route::patch('categories/{category}/attributes/{attribute}', [AdminCategoryController::class, 'updateAttribute'])->name('attributes.update');
        Route::delete('categories/{category}/attributes/{attribute}', [AdminCategoryController::class, 'destroyAttribute'])->name('attributes.destroy');

        Route::get('brands', [AdminBrandController::class, 'index'])->name('brands.index');
        Route::post('brands', [AdminBrandController::class, 'store'])->name('brands.store');
        Route::patch('brands/{brand}', [AdminBrandController::class, 'update'])->name('brands.update');
        Route::delete('brands/{brand}', [AdminBrandController::class, 'destroy'])->name('brands.destroy');

        Route::get('products', [AdminProductController::class, 'index'])->name('products.index');
        Route::get('products/create', [AdminProductController::class, 'create'])->name('products.create');
        Route::post('products', [AdminProductController::class, 'store'])->middleware('throttle:product-media')->name('products.store');
        Route::get('products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
        Route::patch('products/{product}', [AdminProductController::class, 'update'])->name('products.update');
        Route::delete('products/{product}', [AdminProductController::class, 'destroy'])->name('products.destroy');

        Route::post('products/{product}/media', [ProductMediaController::class, 'store'])
            ->middleware('throttle:product-media')->name('products.media.store');
        Route::delete('products/{product}/media/{media}', [ProductMediaController::class, 'destroy'])->name('products.media.destroy');
        Route::post('products/{product}/media/{media}/cover', [ProductMediaController::class, 'cover'])->name('products.media.cover');
    });
