<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Application\CallbackOutcome;
use App\Modules\Payments\Application\HandlePaymentCallback;
use App\Modules\Payments\Application\StartPayment;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Infrastructure\Gateway\FakeGateway;

/**
 * Fixtures for the week-4 payment tests.
 *
 * Every helper goes through the real application service, so a test never writes a payment
 * row the platform could not produce. The fake gateway's "buyer paid" action is explicit:
 * nothing is captured until `fakeGatewayCapture()` records the bank-side fact.
 */
function paymentsStart(User $buyer, Order $order, ?string $key = 'pay-1', array $payload = []): Payment
{
    return app(StartPayment::class)->start($buyer, $order, $key, $payload);
}

/** @param array<string, mixed> $payload */
function paymentsCallback(array $payload): CallbackOutcome
{
    return app(HandlePaymentCallback::class)->handle($payload);
}

function fakeGatewayCapture(Payment $payment, ?int $amount = null): void
{
    app(FakeGateway::class)->simulateCapture(
        $payment->reference,
        $amount ?? (int) $payment->amount,
        $payment->currency,
    );
}
