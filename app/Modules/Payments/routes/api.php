<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

/*
 * Payment ingress (routes/api.php -> /api/v1).
 *
 * The callback is public because the provider is the caller; it is also the least trusted
 * route in the system, which is why it accepts a locator and nothing else. Start and read are
 * buyer-scoped; no request in this file can name an amount.
 */
Route::prefix('api/v1')
    ->name('api.v1.')
    ->group(function (): void {
        Route::post('payments/callback', [PaymentController::class, 'callback'])
            ->middleware('throttle:60,1')
            ->name('payments.callback');

        Route::post('payments/fake/pay', [PaymentController::class, 'fakePay'])
            ->middleware('throttle:30,1')
            ->name('payments.fake.pay');

        Route::middleware(['auth:sanctum', 'throttle:30,1'])->group(function (): void {
            Route::post('orders/{order}/payments', [PaymentController::class, 'start'])
                ->name('payments.start');
            Route::get('payments/{payment}', [PaymentController::class, 'show'])
                ->name('payments.show');
        });
    });
