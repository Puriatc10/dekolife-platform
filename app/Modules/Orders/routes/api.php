<?php

declare(strict_types=1);

use App\Modules\Orders\Http\Controllers\Api\OrderController;
use Illuminate\Support\Facades\Route;

/*
 * Checkout and the buyer's own orders (routes/api.php -> /api/v1).
 *
 * `Idempotency-Key` is required in the body because the command creates an order and holds
 * stock; `quote_hash` is the buyer's acknowledgement of the quote they were shown. No amount
 * is accepted from the client anywhere in this file.
 */
Route::prefix('api/v1')
    ->name('api.v1.')
    ->middleware(['auth:sanctum', 'throttle:30,1'])
    ->group(function (): void {
        Route::post('checkout', [OrderController::class, 'place'])->name('checkout.place');
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    });
