<?php

declare(strict_types=1);

use App\Modules\Payments\Http\Controllers\FakeGatewayWebController;
use App\Modules\Payments\Http\Controllers\PaymentWebController;
use Illuminate\Support\Facades\Route;

/*
 * Web payment flow: the buyer starts a payment from the order page and is handed to the
 * gateway's redirect URL. The fake gateway screen exists only for the local demo; the API's
 * public callback route remains the untrusted ingress for a real provider.
 */
Route::middleware(['web', 'auth', 'password.changed'])->group(function (): void {
    Route::post('orders/{order}/pay', [PaymentWebController::class, 'start'])
        ->whereNumber('order')
        ->name('orders.pay');

    Route::get('payments/fake/{reference}', [FakeGatewayWebController::class, 'show'])
        ->name('payments.fake.show');

    Route::post('payments/fake/{reference}/pay', [FakeGatewayWebController::class, 'pay'])
        ->name('payments.fake.pay');
});
