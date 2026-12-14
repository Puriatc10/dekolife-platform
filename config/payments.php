<?php

declare(strict_types=1);
use App\Modules\Payments\Infrastructure\Gateway\FakeGateway;
use App\Modules\Payments\Infrastructure\Gateway\ZarinpalGateway;

/*
|--------------------------------------------------------------------------
| Payments
|--------------------------------------------------------------------------
|
| ADR-0008 §1/§2: one active gateway, resolved on the server, stored on the payment.
| The selected key is configuration, never a route parameter. A driver that has no
| credentials may be registered but cannot be activated — sandbox values come from
| the environment only, so no merchant id or secret is committed to the repository.
|
*/

return [

    'gateway' => env('PAYMENT_GATEWAY', 'fake'),

    'gateways' => [

        // Deterministic simulator: used by tests and the local demo. It never talks to a
        // bank; `post /api/v1/payments/fake/pay` plays the buyer inside the fake gateway.
        'fake' => [
            'driver' => FakeGateway::class,
        ],

        // One real adapter skeleton behind the same interface. Without PAYMENT_ZARINPAL_MERCHANT_ID
        // every call refuses with GatewayNotConfigured, so it cannot capture by accident.
        'zarinpal' => [
            'driver' => ZarinpalGateway::class,
            'base_url' => env('PAYMENT_ZARINPAL_BASE_URL', 'https://sandbox.zarinpal.com'),
            'merchant_id' => env('PAYMENT_ZARINPAL_MERCHANT_ID'),
            'callback_url' => env('PAYMENT_CALLBACK_URL', rtrim((string) env('APP_URL'), '/').'/api/v1/payments/callback'),
        ],

    ],

];
