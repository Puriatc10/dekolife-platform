<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Domain\Exceptions\PaymentConflictException;
use App\Modules\Payments\Domain\GatewayIntent;
use App\Modules\Payments\Domain\Models\Payment;
use App\Shared\Commerce\TransactionalCommand;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Opens one payment attempt for a placed order.
 *
 * The amount is read from the order row under its lock — `pay_payments.amount` is copied from
 * `ord_orders.grand_total_amount`, never from the request. A client that sends an `amount`,
 * `total` or anything similar is *ignored and audited*, the same rule DEC-102 applies to
 * checkout: refusing would turn a tampered request into a denial of service for a real buyer.
 *
 * The driver call happens after the transaction because it is a network call; the row is
 * created first so a crash leaves a `pay_payments` intent for the pending sweep, not a redirect
 * to nowhere.
 */
final class StartPayment
{
    /** Client-supplied money fields that must never influence a payment. */
    private const FORBIDDEN_AMOUNT_FIELDS = [
        'price', 'unit_price', 'unit_amount', 'amount', 'total', 'total_amount',
        'subtotal', 'subtotal_amount', 'discount', 'discount_amount', 'shipping_amount',
        'grand_total', 'grand_total_amount', 'paid_amount',
    ];

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly AuditLogger $audit,
        private readonly TransactionalCommand $commands,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  the raw request body, inspected only for tampering
     */
    public function start(User $buyer, Order $order, ?string $idempotencyKey = null, array $payload = []): Payment
    {
        if (! $order->isOwnedBy($buyer)) {
            abort(404);
        }

        $this->auditClientAmounts($payload);

        $key = $idempotencyKey === null || $idempotencyKey === ''
            ? 'order:'.$order->getKey().':payment'
            : $idempotencyKey;

        try {
            $payment = $this->commands->run(function () use ($buyer, $order, $key): Payment {
                $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

                if (! $locked->isOwnedBy($buyer)) {
                    abort(404);
                }

                if (
                    ! $locked->isAwaitingPayment()
                    || $locked->expires_at->isPast()
                    || (int) $locked->grand_total_amount <= 0
                ) {
                    throw new PaymentConflictException(
                        'این سفارش در وضعیت قابل پرداخت نیست.',
                        'order_not_payable',
                        ['status' => $locked->status, 'expires_at' => $locked->expires_at->toIso8601String()],
                    );
                }

                $already = Payment::query()
                    ->where('order_id', $locked->getKey())
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->first();

                if ($already !== null) {
                    return $already;
                }

                return Payment::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'reference' => Payment::newReference(),
                    'order_id' => $locked->getKey(),
                    'buyer_user_id' => $buyer->getKey(),
                    'gateway_key' => (string) config('payments.gateway', 'fake'),
                    'currency' => $locked->currency,
                    'amount' => (int) $locked->grand_total_amount,
                    'status' => Payment::STATUS_INITIATED,
                    'application_status' => Payment::APPLICATION_UNAPPLIED,
                    'idempotency_key' => $key,
                    'initiated_at' => now(),
                    'expires_at' => $locked->expires_at,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $payment = Payment::query()
                ->where('order_id', $order->getKey())
                ->where('idempotency_key', $key)
                ->firstOrFail();
        }

        if ($payment->status === Payment::STATUS_INITIATED && $payment->authority === null) {
            return $this->initiate($payment);
        }

        return $payment->fresh();
    }

    private function initiate(Payment $payment): Payment
    {
        $driver = $this->gateways->for($payment->gateway_key);

        $initiation = $driver->initiate(new GatewayIntent(
            $payment->reference,
            (int) $payment->amount,
            $payment->currency,
        ));

        $payment->forceFill([
            'authority' => $initiation->authority,
            'redirect_url' => $initiation->redirectUrl,
            'status' => Payment::STATUS_PENDING,
            'updated_at' => now(),
        ])->save();

        $this->audit->log('payments.start.initiated', [
            'reference' => $payment->reference,
            'order_id' => (int) $payment->order_id,
            'amount' => (int) $payment->amount,
            'gateway' => $payment->gateway_key,
        ], $payment);

        return $payment->fresh();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function auditClientAmounts(array $payload): void
    {
        $found = [];

        foreach (self::FORBIDDEN_AMOUNT_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                $found[] = $field;
            }
        }

        if ($found === []) {
            return;
        }

        $this->audit->log('payments.start.client_amount_ignored', ['fields' => $found]);
    }
}
