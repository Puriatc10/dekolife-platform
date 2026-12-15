<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Inventory\Application\ReservationService;
use App\Modules\Orders\Application\OrderStatusProjector;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\GatewayIntent;
use App\Modules\Payments\Domain\GatewayResult;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use App\Shared\Commerce\TransactionalCommand;

/**
 * Turns a public callback into at most one applied capture (ADR-0014 §§2–7).
 *
 * The callback is an untrusted hint: `reference` only *locates* the payment. Status, amount,
 * order id and card data in the payload are never read. The authority decision is the
 * driver's server-to-server `verify()` against the stored reference, amount and currency.
 *
 * Concurrency is serialised by the payment row lock: two callbacks, a replay and a parallel
 * browser return all pass through one `SELECT … FOR UPDATE`, so the second sees
 * `application_status='applied'` and becomes a duplicate — no second order transition, stock
 * movement, refund or event. Verification runs *before* that transaction, so no network call
 * is ever made while a row is locked.
 */
final class HandlePaymentCallback
{
    private ?OrderPaid $pendingPaidEvent = null;

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly ReservationService $reservations,
        private readonly RequestRefund $refunds,
        private readonly AuditLogger $audit,
        private readonly TransactionalCommand $commands,
        private readonly OrderStatusProjector $projector,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload): CallbackOutcome
    {
        $rawReference = $payload['reference'] ?? '';
        $reference = is_string($rawReference) || is_int($rawReference)
            ? trim((string) $rawReference)
            : '';

        if (strlen($reference) > 64) {
            $reference = '';
        }

        $payment = $reference === ''
            ? null
            : Payment::query()->where('reference', $reference)->first();

        if ($payment === null) {
            $this->audit->log('payments.callback.unknown_reference', [
                'reference' => $reference,
                'fields' => array_keys($payload),
            ]);

            return new CallbackOutcome(PaymentCallback::RESULT_UNKNOWN);
        }

        $payloadHash = hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        // The stored driver, never a route parameter (ADR-0014 §1). Outside any transaction:
        // this is a network call and a timeout must not hold a row lock.
        $driver = $this->gateways->for($payment->gateway_key);

        $result = $driver->verify(new GatewayIntent(
            $payment->reference,
            (int) $payment->amount,
            $payment->currency,
            $payment->authority,
        ));

        if (! $result->isCaptured()) {
            $this->recordReceipt($payment, $payloadHash, PaymentCallback::RESULT_REJECTED);

            $this->audit->log('payments.callback.rejected', [
                'reference' => $payment->reference,
                'verification' => $result->status,
                'message' => $result->message,
            ], $payment);

            return new CallbackOutcome(PaymentCallback::RESULT_REJECTED, (int) $payment->getKey());
        }

        $this->pendingPaidEvent = null;

        /** @var CallbackOutcome */
        $outcome = $this->commands->run(
            fn (): CallbackOutcome => $this->capture((int) $payment->getKey(), $result, $payloadHash),
        );

        /** @var OrderPaid|null $paidEvent */
        $paidEvent = $this->pendingPaidEvent;
        $this->pendingPaidEvent = null;

        if ($paidEvent !== null) {
            event($paidEvent);
        }

        return $outcome;
    }

    private function capture(int $paymentId, GatewayResult $result, string $payloadHash): CallbackOutcome
    {
        $this->pendingPaidEvent = null;
        // The mutation target: without this row lock two callbacks both read `unapplied` and
        // both apply the capture. Everything below depends on this read being serialised.
        $payment = Payment::query()->whereKey($paymentId)->lockForUpdate()->firstOrFail();

        if ($payment->isApplied()) {
            return $this->finish($payment, $payloadHash, PaymentCallback::RESULT_DUPLICATE);
        }

        if ($payment->application_status === Payment::APPLICATION_LATE_CAPTURE || $payment->status === Payment::STATUS_MISMATCH) {
            return $this->finish($payment, $payloadHash, PaymentCallback::RESULT_DUPLICATE);
        }

        $gatewayReference = $result->gatewayReference;
        $verifiedAmount = $result->verifiedAmount;

        // Write-once binding: a different reference on a bound payment, or a reference that
        // already funded another payment, is never applied (ADR-0014 §4.2).
        $rebound = $payment->gateway_reference !== null && $payment->gateway_reference !== $gatewayReference;
        $claimed = Payment::query()
            ->where('gateway_reference', $gatewayReference)
            ->whereKeyNot($payment->getKey())
            ->exists();

        if ($rebound || $claimed) {
            $payment->forceFill([
                'status' => Payment::STATUS_MISMATCH,
                'captured_amount' => $verifiedAmount,
                'updated_at' => now(),
            ])->save();

            $this->audit->log('payments.capture.reference_conflict', [
                'reference' => $payment->reference,
                'gateway_reference' => $gatewayReference,
                'rebound' => $rebound,
                'claimed_by_another_payment' => $claimed,
            ], $payment);

            return $this->finish($payment, $payloadHash, PaymentCallback::RESULT_MISMATCH);
        }

        // Amount or currency differ from the stored intent: real money, never an order.
        if ($verifiedAmount !== (int) $payment->amount || $result->currency !== $payment->currency) {
            return $this->recordMismatch($payment, $verifiedAmount, $gatewayReference, $payloadHash);
        }

        // The ladder continues in the checkout order: payment → parent order → stock rows
        // ascending → reservations (the commit inside the reservation service).
        $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->first();

        $live = $order !== null
            && $order->isAwaitingPayment()
            && $order->expires_at->isFuture()
            && $verifiedAmount === (int) $order->grand_total_amount
            && $this->reservations->allHeldFor($order);

        if (! $live) {
            return $this->recordLateCapture($payment, $verifiedAmount, $gatewayReference, $payloadHash);
        }

        $this->reservations->commitForOrder($order);

        $now = now();

        $paidSubOrders = SubOrder::query()
            ->where('order_id', $order->getKey())
            ->where('status', SubOrder::STATUS_AWAITING_PAYMENT)
            ->orderBy('id')
            ->get();

        foreach ($paidSubOrders as $subOrder) {
            $subOrder->forceFill([
                'status' => SubOrder::STATUS_PAID,
                'updated_at' => $now,
            ])->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->getKey(),
                'sub_order_id' => $subOrder->getKey(),
                'from_status' => SubOrder::STATUS_AWAITING_PAYMENT,
                'to_status' => SubOrder::STATUS_PAID,
                'actor_type' => OrderStatusHistory::ACTOR_SYSTEM,
                'reason_code' => 'payment_captured',
                'transition_key' => 'sub_order:'.$subOrder->getKey().':payment_captured',
                'occurred_at' => $now,
            ]);
        }

        $parentStatus = $this->projector->forOrder($order);

        $order->forceFill([
            'status' => $parentStatus,
            'payment_status' => Order::PAYMENT_PAID,
            'paid_amount' => $verifiedAmount,
            'paid_at' => $now,
            'lock_version' => $order->lock_version + 1,
            'updated_at' => $now,
        ])->save();

        OrderStatusHistory::query()->create([
            'order_id' => $order->getKey(),
            'from_status' => Order::STATUS_AWAITING_PAYMENT,
            'to_status' => Order::STATUS_PAID,
            'actor_type' => OrderStatusHistory::ACTOR_SYSTEM,
            'reason_code' => 'payment_captured',
            'transition_key' => 'order:'.$order->getKey().':paid',
            'from_lock_version' => $order->lock_version - 1,
            'to_lock_version' => $order->lock_version,
            'occurred_at' => $now,
        ]);

        $payment->forceFill([
            'status' => Payment::STATUS_CAPTURED,
            'application_status' => Payment::APPLICATION_APPLIED,
            'captured_amount' => $verifiedAmount,
            'gateway_reference' => $gatewayReference,
            'captured_at' => $now,
            'updated_at' => $now,
        ])->save();

        $outcome = $this->finish($payment, $payloadHash, PaymentCallback::RESULT_APPLIED);

        $this->audit->log('payments.capture.applied', [
            'reference' => $payment->reference,
            'order_id' => (int) $order->getKey(),
            'amount' => $verifiedAmount,
        ], $payment);

        // ADR-0014 §4.5: emitted once, after the transaction that applied the capture commits.
        // Buffered rather than dispatched inline so a 40001 retry cannot emit a phantom event.
        $this->pendingPaidEvent = new OrderPaid(
            (int) $order->getKey(),
            (int) $payment->getKey(),
            $verifiedAmount,
            $now->toIso8601String(),
            $this->subOrderPayload((int) $order->getKey()),
        );

        return $outcome;
    }

    private function recordMismatch(Payment $payment, int $verifiedAmount, string $gatewayReference, string $payloadHash): CallbackOutcome
    {
        $payment->forceFill([
            'status' => Payment::STATUS_MISMATCH,
            'captured_amount' => $verifiedAmount,
            'gateway_reference' => $gatewayReference,
            'captured_at' => now(),
            'updated_at' => now(),
        ])->save();

        $refund = $this->refunds->request($payment, $verifiedAmount, PaymentRefund::REASON_MISMATCH);

        $this->audit->log('payments.capture.amount_mismatch', [
            'reference' => $payment->reference,
            'expected_amount' => (int) $payment->amount,
            'verified_amount' => $verifiedAmount,
            'refund_id' => (int) $refund->getKey(),
        ], $payment);

        return $this->finish($payment, $payloadHash, PaymentCallback::RESULT_MISMATCH);
    }

    private function recordLateCapture(Payment $payment, int $verifiedAmount, string $gatewayReference, string $payloadHash): CallbackOutcome
    {
        $payment->forceFill([
            'status' => Payment::STATUS_CAPTURED,
            'application_status' => Payment::APPLICATION_LATE_CAPTURE,
            'captured_amount' => $verifiedAmount,
            'gateway_reference' => $gatewayReference,
            'captured_at' => now(),
            'updated_at' => now(),
        ])->save();

        $refund = $this->refunds->request($payment, $verifiedAmount, PaymentRefund::REASON_LATE_CAPTURE);

        $this->audit->log('payments.capture.late', [
            'reference' => $payment->reference,
            'order_id' => (int) $payment->order_id,
            'verified_amount' => $verifiedAmount,
            'refund_id' => (int) $refund->getKey(),
        ], $payment);

        return $this->finish($payment, $payloadHash, PaymentCallback::RESULT_LATE_CAPTURE);
    }

    /** Store the receipt (redacted) and return its stable result. */
    private function finish(Payment $payment, string $payloadHash, string $result): CallbackOutcome
    {
        $this->recordReceipt($payment, $payloadHash, $result);

        return new CallbackOutcome($result, (int) $payment->getKey());
    }

    private function recordReceipt(Payment $payment, string $payloadHash, string $result): void
    {
        PaymentCallback::query()->create([
            'payment_id' => $payment->getKey(),
            'reference' => $payment->reference,
            'payload_hash' => $payloadHash,
            'result' => $result,
            'source' => 'callback',
            'redacted_json' => ['reference' => $payment->reference],
            'received_at' => now(),
        ]);
    }

    /**
     * @return array<int, array{sub_order_id: int, seller_user_id: int, total_amount: int}>
     */
    private function subOrderPayload(int $orderId): array
    {
        return SubOrder::query()
            ->where('order_id', $orderId)
            ->orderBy('id')
            ->get()
            ->map(static fn (SubOrder $subOrder): array => [
                'sub_order_id' => (int) $subOrder->getKey(),
                'seller_user_id' => (int) $subOrder->seller_user_id,
                'total_amount' => (int) $subOrder->total_amount,
            ])
            ->all();
    }
}
