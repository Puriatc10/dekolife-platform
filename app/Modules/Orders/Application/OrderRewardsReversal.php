<?php

declare(strict_types=1);

namespace App\Modules\Orders\Application;

use App\Modules\Loyalty\Application\OrderPoints;
use App\Modules\Merchants\Application\CommissionLedger;
use App\Modules\Orders\Domain\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Reverses an order's reward postings once when the order is refunded or cancelled.
 *
 * Each reversal is its own append-only posting with its own unique key, so the same refund
 * retried or reported twice cannot reverse twice. An order that was never paid has no award
 * rows, so nothing is created (late capture and mismatch take this path).
 */
final class OrderRewardsReversal
{
    public function __construct(
        private readonly OrderPoints $points,
        private readonly CommissionLedger $commissions,
    ) {}

    public function reverseForOrder(Order|int $order, ?int $refundAmount = null): void
    {
        $orderId = $order instanceof Order ? (int) $order->getKey() : $order;

        DB::transaction(function () use ($orderId, $refundAmount): void {
            $locked = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            if ($locked !== null && (int) $locked->paid_amount > 0 && (int) $locked->refunded_amount === 0) {
                $recorded = $refundAmount === null
                    ? (int) $locked->paid_amount
                    : max(0, min((int) $locked->paid_amount, $refundAmount));

                if ($recorded > 0) {
                    $locked->forceFill(['refunded_amount' => $recorded])->save();
                }
            }

            $this->points->reverseForOrder($orderId, $refundAmount);
            $this->commissions->reverseForOrder($orderId, $refundAmount);
        });
    }
}
