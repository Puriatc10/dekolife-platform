<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Application;

use App\Models\User;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Shared\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Simple amount-based points on a paid order: `floor(paidAmount / toman_per_point)` credited
 * once to the buyer. The idempotency key is per (order, type), so a replayed `OrderPaid` or a
 * retry after a deadlock credits once; a reversal is a separate posting with its own key.
 */
final class OrderPoints
{
    public function __construct(private readonly PointsLedger $ledger) {}

    public function credit(OrderPaid $event): ?PointEntry
    {
        $ratio = (int) config('loyalty.accrual.toman_per_point', 10_000);

        if ($ratio <= 0) {
            throw new InvalidArgumentException('نسبت امتیاز به مبلغ باید عددی مثبت باشد.');
        }

        $points = intdiv($event->paidAmount, $ratio);

        if ($points <= 0) {
            return null;
        }

        return DB::transaction(function () use ($event, $points): ?PointEntry {
            $order = Order::query()->whereKey($event->orderId)->lockForUpdate()->first();

            if ($order === null) {
                return null;
            }

            $buyer = User::query()->find((int) $order->buyer_user_id);

            if ($buyer === null) {
                return null;
            }

            $award = $this->ledger->award(
                $buyer,
                $points,
                'order_paid',
                'order:'.$event->orderId.':points:award',
                'order',
                $event->orderId,
            );

            $refundedAmount = $order->effectiveRefundedAmount();

            if ($refundedAmount > 0) {
                $this->reverseLockedOrder($order, $refundedAmount, $award);
            }

            return $award;
        });
    }

    /** Reverse the points this order credited, once per amount step, with append-only unique keys. */
    public function reverseForOrder(int $orderId, ?int $refundAmount = null, ?int $subOrderId = null): ?PointEntry
    {
        return DB::transaction(function () use ($orderId, $refundAmount, $subOrderId): ?PointEntry {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            $award = PointEntry::query()
                ->where('reference', 'order:'.$orderId.':points:award')
                ->first();

            if ($award === null) {
                return null;
            }

            return $this->reverseLockedOrder($order, $refundAmount, $award, $orderId, $subOrderId);
        });
    }

    private function reverseLockedOrder(
        ?Order $order,
        ?int $refundAmount,
        PointEntry $award,
        ?int $orderId = null,
        ?int $subOrderId = null,
    ): ?PointEntry {
        $recordedRefund = $order !== null && $order->effectiveRefundedAmount() > 0
            ? $order->effectiveRefundedAmount()
            : null;
        $effectiveRefund = $refundAmount === null
            ? $recordedRefund
            : ($recordedRefund === null ? $refundAmount : max($refundAmount, $recordedRefund));

        if ($effectiveRefund !== null && $effectiveRefund <= 0) {
            return null;
        }

        $paidAmount = $order === null ? 0 : (int) $order->paid_amount;
        $awardPoints = (int) $award->points;

        $targetReversePoints = $effectiveRefund === null || $paidAmount <= 0 || $effectiveRefund >= $paidAmount
            ? $awardPoints
            : min($awardPoints, Money::proportional($awardPoints, $effectiveRefund, $paidAmount));

        if ($targetReversePoints <= 0) {
            return null;
        }

        $sourceId = $orderId ?? (int) ($order?->getKey() ?? $award->source_id ?? 0);

        $alreadyReversed = abs((int) PointEntry::query()
            ->where('source_type', 'order')
            ->where('source_id', $sourceId)
            ->where('entry_type', PointEntry::TYPE_REVERSE)
            ->sum('points'));

        $delta = $targetReversePoints - $alreadyReversed;

        if ($delta <= 0) {
            return PointEntry::query()
                ->where('source_type', 'order')
                ->where('source_id', $sourceId)
                ->where('entry_type', PointEntry::TYPE_REVERSE)
                ->orderBy('id')
                ->first();
        }

        $buyer = User::query()->find($award->user_id);

        if ($buyer === null) {
            return null;
        }

        $reference = $alreadyReversed === 0
            ? 'order:'.$sourceId.':points:reverse'
            : 'order:'.$sourceId.':points:reverse:'.($subOrderId !== null ? 'sub_order:'.$subOrderId : 'step:'.$alreadyReversed);

        return $this->ledger->reverse(
            $buyer,
            $delta,
            'order_reversed',
            $reference,
            'order',
            $sourceId,
        );
    }
}
