<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Modules\Orders\Application\OrderRewardsReversal;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The single writer of `pay_refunds` (ADR-0014 §6/§7, DEC-112, RV-12).
 *
 * A refund is a **separate posting** from the capture, and `firstOrCreate` on the unique
 * `payment_id` is what makes "two jobs cannot double refund" true even if one of them runs
 * outside the capture transaction later. The deterministic `reference` gives Finance the same
 * idempotency key a retried posting needs.
 *
 * When the refunded payment is the applied capture of a paid order, the order's points and
 * pending commissions are reversed once with their own unique keys. A late capture or a
 * mismatch is not the applied payment of a paid order, so it creates no reward and no
 * reversal.
 *
 * The row is an *instruction*: the provider call and its `completed`/`pending_manual` outcome
 * belong to the refund worker, not to the callback that discovered the money.
 */
final class RequestRefund
{
    public function __construct(private readonly OrderRewardsReversal $rewards) {}

    public function request(Payment $payment, int $amount, string $reason): PaymentRefund
    {
        return DB::transaction(function () use ($payment, $amount, $reason): PaymentRefund {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->first();

            $existing = PaymentRefund::query()
                ->where('payment_id', $payment->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $this->reversePaidOrderRewards($locked, (int) $existing->amount);

                return $existing;
            }

            try {
                $refund = PaymentRefund::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'payment_id' => $payment->getKey(),
                    'order_id' => (int) $payment->order_id,
                    'amount' => $amount,
                    'reason_code' => $reason,
                    'status' => PaymentRefund::STATUS_REQUESTED,
                    'reference' => 'refund:'.$payment->getKey().':'.$reason,
                    'requested_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $refund = PaymentRefund::query()
                    ->where('payment_id', $payment->getKey())
                    ->firstOrFail();
            }

            $this->reversePaidOrderRewards($locked, (int) $refund->amount);

            return $refund;
        });
    }

    private function reversePaidOrderRewards(?Payment $payment, int $refundAmount): void
    {
        if ($payment === null || $payment->application_status !== Payment::APPLICATION_APPLIED) {
            return;
        }

        $order = Order::query()
            ->whereKey($payment->order_id)
            ->whereIn('payment_status', [Order::PAYMENT_PAID, Order::PAYMENT_PARTIALLY_REFUNDED, Order::PAYMENT_REFUNDED])
            ->first();

        if ($order !== null) {
            $this->rewards->reverseForOrder($order, $refundAmount);
        }
    }
}
