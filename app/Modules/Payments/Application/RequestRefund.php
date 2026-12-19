<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Modules\Orders\Application\OrderRewardsReversal;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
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

    /**
     * Request or expand a cancellation refund for one sub-order on the order's applied payment,
     * keeping one `pay_refunds` row per payment and reversing only the cancelled sub-order's rewards.
     */
    public function requestForSubOrderCancellation(
        Payment $payment,
        Order $order,
        SubOrder $subOrder,
        int $cumulativeCancelledAmount,
    ): PaymentRefund {
        return DB::transaction(function () use ($payment, $order, $subOrder, $cumulativeCancelledAmount): PaymentRefund {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            $maxRefundable = (int) ($locked->captured_amount ?? $locked->amount);
            $targetAmount = max(0, min($maxRefundable, $cumulativeCancelledAmount));

            if ($targetAmount <= 0) {
                throw new SubOrderTransitionException(
                    'مبلغ بازگشت وجه معتبر نیست.',
                    'invalid_refund_amount',
                    ['order_id' => (int) $order->getKey(), 'sub_order_id' => (int) $subOrder->getKey()],
                );
            }

            $existing = PaymentRefund::query()
                ->where('payment_id', $locked->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->reason_code !== PaymentRefund::REASON_CANCELLATION) {
                    throw new SubOrderTransitionException(
                        'پرداخت این سفارش قبلاً به دلیل دیگری مرجوع شده است.',
                        'payment_already_refunded',
                        ['payment_id' => (int) $locked->getKey(), 'reason_code' => $existing->reason_code],
                    );
                }

                if ($existing->status !== PaymentRefund::STATUS_REQUESTED) {
                    throw new SubOrderTransitionException(
                        'درخواست بازگشت وجه قبلی پردازش شده و قابل افزایش نیست.',
                        'refund_already_processed',
                        ['refund_id' => (int) $existing->getKey(), 'status' => $existing->status],
                    );
                }

                if ((int) $existing->amount !== $targetAmount) {
                    $existing->forceFill([
                        'amount' => $targetAmount,
                        'updated_at' => now(),
                    ])->save();
                }

                $this->rewards->reverseForSubOrderCancellation($order, $subOrder, $targetAmount);

                return $existing;
            }

            try {
                $refund = PaymentRefund::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'payment_id' => $locked->getKey(),
                    'order_id' => (int) $locked->order_id,
                    'amount' => $targetAmount,
                    'reason_code' => PaymentRefund::REASON_CANCELLATION,
                    'status' => PaymentRefund::STATUS_REQUESTED,
                    'reference' => 'refund:'.$locked->getKey().':'.PaymentRefund::REASON_CANCELLATION,
                    'requested_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $refund = PaymentRefund::query()
                    ->where('payment_id', $locked->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $this->rewards->reverseForSubOrderCancellation($order, $subOrder, $targetAmount);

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
