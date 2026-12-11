<?php

declare(strict_types=1);

use App\Modules\Cart\Http\Controllers\Api\CartController;
use Illuminate\Support\Facades\Route;

/*
 * The cart API (routes/api.php -> /api/v1). Token only: a cart belongs to exactly one
 * authenticated buyer, so there is no guest basket and no cart id in any path.
 */
Route::prefix('api/v1/cart')
    ->name('api.v1.cart.')
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/', [CartController::class, 'show'])->name('show');
        Route::delete('/', [CartController::class, 'clear'])->name('clear');
        Route::post('items', [CartController::class, 'store'])->name('items.store');
        Route::patch('items/{cartItem}', [CartController::class, 'update'])->name('items.update');
        Route::delete('items/{cartItem}', [CartController::class, 'destroy'])->name('items.destroy');
    });
