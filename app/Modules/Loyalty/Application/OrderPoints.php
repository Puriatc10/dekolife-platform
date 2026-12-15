<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Application;

use App\Models\User;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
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

        $buyerId = Order::query()->whereKey($event->orderId)->value('buyer_user_id');
        $buyer = $buyerId === null ? null : User::query()->find((int) $buyerId);

        if ($buyer === null) {
            return null;
        }

        return $this->ledger->award(
            $buyer,
            $points,
            'order_paid',
            'order:'.$event->orderId.':points:award',
            'order',
            $event->orderId,
        );
    }

    /** Reverse the points this order credited, once, with a separate unique key. */
    public function reverseForOrder(int $orderId): ?PointEntry
    {
        $award = PointEntry::query()
            ->where('reference', 'order:'.$orderId.':points:award')
            ->first();

        if ($award === null) {
            return null;
        }

        $buyer = User::query()->find($award->user_id);

        if ($buyer === null) {
            return null;
        }

        return $this->ledger->reverse(
            $buyer,
            (int) $award->points,
            'order_reversed',
            'order:'.$orderId.':points:reverse',
            'order',
            $orderId,
        );
    }
}
