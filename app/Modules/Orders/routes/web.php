<?php

declare(strict_types=1);

use App\Modules\Orders\Http\Controllers\Buyer\OrderController as BuyerOrderController;
use App\Modules\Orders\Http\Controllers\CheckoutController;
use App\Modules\Orders\Http\Controllers\Supplier\SubOrderController as SupplierSubOrderController;
use Illuminate\Support\Facades\Route;

/*
 * Week 5 panels: the supplier's own sub-orders and the buyer's own orders.
 *
 * Ownership is scoped in the query (seller_user_id / buyer_user_id), so a foreign id is a
 * 404; the active-role middleware keeps each URL inside its own role's panel. The store
 * panel gets the same buyer screens under /store so a store buys at its own level and still
 * follows the order.
 */

Route::middleware(['web', 'auth', 'password.changed'])
    ->post('checkout', [CheckoutController::class, 'place'])
    ->name('checkout.place');

Route::middleware(['web', 'auth', 'password.changed', 'active-role:supplier'])
    ->prefix('supplier/sub-orders')
    ->name('supplier.sub-orders.')
    ->group(function (): void {
        Route::get('/', [SupplierSubOrderController::class, 'index'])->name('index');
        Route::get('{subOrder}', [SupplierSubOrderController::class, 'show'])->whereNumber('subOrder')->name('show');
        Route::post('{subOrder}/confirm', [SupplierSubOrderController::class, 'confirm'])->whereNumber('subOrder')->name('confirm');
        Route::post('{subOrder}/ship', [SupplierSubOrderController::class, 'ship'])->whereNumber('subOrder')->name('ship');
    });

Route::middleware(['web', 'auth', 'password.changed', 'active-role:consumer'])
    ->prefix('account/orders')
    ->name('account.orders.')
    ->group(function (): void {
        Route::get('/', [BuyerOrderController::class, 'index'])->name('index');
        Route::get('{order}', [BuyerOrderController::class, 'show'])->whereNumber('order')->name('show');
        Route::post('{order}/sub-orders/{subOrder}/deliver', [BuyerOrderController::class, 'deliver'])
            ->whereNumber(['order', 'subOrder'])
            ->name('sub-orders.deliver');
    });

Route::middleware(['web', 'auth', 'password.changed', 'active-role:store'])
    ->prefix('store/orders')
    ->name('store.orders.')
    ->group(function (): void {
        Route::get('/', [BuyerOrderController::class, 'index'])->name('index');
        Route::get('{order}', [BuyerOrderController::class, 'show'])->whereNumber('order')->name('show');
        Route::post('{order}/sub-orders/{subOrder}/deliver', [BuyerOrderController::class, 'deliver'])
            ->whereNumber(['order', 'subOrder'])
            ->name('sub-orders.deliver');
    });
