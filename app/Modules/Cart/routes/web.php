<?php

declare(strict_types=1);

use App\Modules\Cart\Http\Controllers\CartController;
use Illuminate\Support\Facades\Route;

/*
 * Buyer cart screens (Blade, session-authenticated).
 *
 * A cart belongs to the signed-in user and its prices resolve from the active role, so the
 * check-out total is always the server's quote. Guests are sent to login by the auth guard.
 */
Route::middleware(['web', 'auth', 'password.changed'])->group(function (): void {
    Route::get('cart', [CartController::class, 'show'])->name('cart.show');
    Route::post('cart/items', [CartController::class, 'store'])->name('cart.items.store');
    Route::patch('cart/items/{cartItem}', [CartController::class, 'update'])
        ->whereNumber('cartItem')
        ->name('cart.items.update');
    Route::delete('cart/items/{cartItem}', [CartController::class, 'destroy'])
        ->whereNumber('cartItem')
        ->name('cart.items.destroy');
});
