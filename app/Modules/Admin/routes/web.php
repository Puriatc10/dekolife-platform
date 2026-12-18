<?php

declare(strict_types=1);

use App\Modules\Admin\Http\Controllers\CounterController;
use App\Modules\Admin\Http\Controllers\DashboardController;
use App\Modules\Admin\Http\Controllers\OrderController;
use App\Modules\Admin\Http\Controllers\PaymentController;
use App\Modules\Admin\Http\Controllers\RefundController;
use App\Modules\Admin\Http\Controllers\SubOrderController;
use App\Modules\Admin\Http\Controllers\TwoFactorController;
use App\Modules\Admin\Http\Controllers\UserController;
use App\Modules\Merchants\Http\Controllers\Admin\MerchantReviewController;
use Illuminate\Support\Facades\Route;

/*
 * Admin panel routes (پیوست ۱ بند ۷: a separate path with mandatory 2FA).
 *
 * The guard is `admin`, so an ordinary storefront session cannot reach these routes even
 * if the URL is guessed; the role check follows, then the second factor.
 */
Route::middleware(['web', 'auth'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('2fa', [TwoFactorController::class, 'show'])->name('2fa.show');

        // Five attempts a minute per account + address (AdminServiceProvider defines the
        // limiter); the controller adds the longer lockout behind it.
        Route::post('2fa', [TwoFactorController::class, 'verify'])
            ->middleware('throttle:admin-2fa')
            ->name('2fa.verify');

        Route::middleware(['active-role:admin', 'password.changed', 'admin.2fa'])->group(function (): void {
            Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

            // Store/supplier profile review: the only place those roles are granted.
            Route::get('merchants', [MerchantReviewController::class, 'index'])->name('merchants.index');
            Route::post('merchants/{profile}/approve', [MerchantReviewController::class, 'approve'])->name('merchants.approve');
            Route::post('merchants/{profile}/reject', [MerchantReviewController::class, 'reject'])->name('merchants.reject');

            // Week 5: user management, read-only operations lists, and the sub-order cancel path.
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::post('users/{user}/approve', [UserController::class, 'approve'])->whereNumber('user')->name('users.approve');
            Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->whereNumber('user')->name('users.deactivate');

            Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');

            Route::get('sub-orders', [SubOrderController::class, 'index'])->name('sub-orders.index');
            Route::get('sub-orders/{subOrder}', [SubOrderController::class, 'show'])->whereNumber('subOrder')->name('sub-orders.show');
            Route::post('sub-orders/{subOrder}/cancel', [SubOrderController::class, 'cancel'])
                ->whereNumber('subOrder')
                ->name('sub-orders.cancel');

            Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
            Route::get('counters', [CounterController::class, 'index'])->name('counters.index');
        });
    });
