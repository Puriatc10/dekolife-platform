<?php

declare(strict_types=1);

use App\Modules\Orders\Http\Controllers\Api\FulfilmentController;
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

        Route::get('supplier/sub-orders', [FulfilmentController::class, 'supplierIndex'])->name('supplier.sub-orders.index');
        Route::get('supplier/sub-orders/{subOrder}', [FulfilmentController::class, 'supplierShow'])->name('supplier.sub-orders.show');
        Route::post('supplier/sub-orders/{subOrder}/confirm', [FulfilmentController::class, 'confirm'])->name('supplier.sub-orders.confirm');
        Route::post('supplier/sub-orders/{subOrder}/ship', [FulfilmentController::class, 'ship'])->name('supplier.sub-orders.ship');

        Route::post('orders/sub-orders/{subOrder}/deliver', [FulfilmentController::class, 'deliver'])->name('orders.sub-orders.deliver');
        Route::post('admin/sub-orders/{subOrder}/cancel', [FulfilmentController::class, 'cancel'])->name('admin.sub-orders.cancel');
    });
