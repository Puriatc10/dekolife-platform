<?php

declare(strict_types=1);

use App\Modules\Catalog\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

/*
 * Catalog read API for the mobile client (پیوست ۱: the same catalog, token or guest).
 *
 * No auth middleware: browsing is public. When a bearer token is present the controller
 * resolves its user for the price level, and `X-Active-Role` opts a partner into their own
 * level; the default is consumer (ADR-0011).
 */
Route::prefix('api/v1/catalog')
    ->name('api.v1.catalog.')
    ->middleware('throttle:60,1')
    ->group(function (): void {
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('products/{slug}', [ProductController::class, 'show'])->name('products.show');
    });
