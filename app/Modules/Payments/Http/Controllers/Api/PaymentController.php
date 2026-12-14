<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http\Controllers\Api;

use App\Models\User;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Application\HandlePaymentCallback;
use App\Modules\Payments\Application\StartPayment;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Infrastructure\Gateway\FakeGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Payment start/read for the buyer, plus the public callback ingress.
 *
 * Ownership is resolved by `buyer_user_id`, so another buyer's order or payment is a 404,
 * never a 403 that would confirm it exists. The callback accepts only a `reference`: the
 * amount, status and order id a provider (or a forger) sends are not read here at all.
 */
final class PaymentController
{
    public function __construct(
        private readonly StartPayment $start,
        private readonly HandlePaymentCallback $callbacks,
    ) {}

    /** POST /api/v1/orders/{order}/payments — the amount comes from the order row. */
    public function start(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['nullable', 'string', 'max:128'],
        ]);

        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $this->user($request)->getKey())
            ->firstOrFail();

        $payment = $this->start->start(
            $this->user($request),
            $model,
            isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : null,
            $request->all(),
        );

        return response()->json(['data' => $this->present($payment)], 201);
    }

    /** GET /api/v1/payments/{payment} — a foreign payment is a 404. */
    public function show(Request $request, int $payment): JsonResponse
    {
        $model = Payment::query()
            ->whereKey($payment)
            ->where('buyer_user_id', $this->user($request)->getKey())
            ->firstOrFail();

        return response()->json(['data' => $this->present($model)]);
    }

    /** POST /api/v1/payments/callback — public, untrusted, idempotent. */
    public function callback(Request $request): JsonResponse
    {
        $outcome = $this->callbacks->handle($request->all());

        return response()->json(['data' => ['result' => $outcome->result]]);
    }

    /**
     * POST /api/v1/payments/fake/pay — the fake gateway's "buyer paid" action for the local demo.
     * Refused unless the fake driver is the active gateway and the app is local/testing.
     */
    public function fakePay(Request $request): JsonResponse
    {
        abort_unless(
            config('payments.gateway') === 'fake' && app()->environment(['local', 'testing']),
            404,
        );

        $data = $request->validate(['reference' => ['required', 'string', 'max:64']]);

        $payment = Payment::query()->where('reference', (string) $data['reference'])->firstOrFail();

        app(FakeGateway::class)->simulateCapture($payment->reference, (int) $payment->amount);

        return response()->json(['data' => ['simulated' => true]]);
    }

    /** @return array<string, mixed> */
    private function present(Payment $payment): array
    {
        return [
            'public_id' => $payment->public_id,
            'reference' => $payment->reference,
            'order_id' => (int) $payment->order_id,
            'status' => $payment->status,
            'application_status' => $payment->application_status,
            'gateway' => $payment->gateway_key,
            'currency' => $payment->currency,
            'amount' => (int) $payment->amount,
            'authority' => $payment->authority,
            'redirect_url' => $payment->redirect_url,
            'initiated_at' => $payment->initiated_at->toIso8601String(),
            'captured_at' => $payment->captured_at?->toIso8601String(),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
