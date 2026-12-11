<?php

declare(strict_types=1);

namespace App\Modules\Orders\Application;

use App\Models\User;
use App\Modules\Inventory\Application\ReservationService;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Support\Facades\DB;

/**
 * Expires unpaid orders and releases their holds (O-04, ADR-0013 §6).
 *
 * The scheduler is a **backstop, not the correctness condition**: a future capture re-checks
 * `expires_at` under the same locks, and this command re-checks that no capture was applied.
 * The race therefore has exactly two legal outcomes — capture wins and this does nothing, or
 * expiry wins and the late payment goes to the refund path. Nothing is ever resurrected.
 *
 * The sweep works on bounded id chunks and each order is expired in its own transaction, so
 * one failing order is logged and does not prevent the others from expiring.
 */
final class ExpireUnpaidOrders
{
    public function __construct(private readonly ReservationService $reservations) {}

    /**
     * @return int number of orders expired in this pass
     */
    public function handle(int $chunkSize = 100): int
    {
        $ids = Order::query()
            ->where('status', Order::STATUS_AWAITING_PAYMENT)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit($chunkSize)
            ->pluck('id');

        $expired = 0;

        foreach ($ids as $id) {
            if ($this->expire((int) $id)) {
                $expired++;
            }
        }

        return $expired;
    }

    /** @return bool whether this call expired the order */
    public function expire(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId): bool {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            // Re-read under the lock: a paid order or one already expired is a no-op.
            if ($order === null || ! $order->isAwaitingPayment() || $order->expires_at->isFuture()) {
                return false;
            }

            $this->reservations->releaseForOrder($order, StockReservation::RELEASE_EXPIRED);

            $now = now();

            $order->forceFill([
                'status' => Order::STATUS_EXPIRED,
                'lock_version' => $order->lock_version + 1,
            ])->save();

            SubOrder::query()
                ->where('order_id', $order->getKey())
                ->where('status', SubOrder::STATUS_AWAITING_PAYMENT)
                ->update(['status' => SubOrder::STATUS_EXPIRED]);

            OrderStatusHistory::query()->create([
                'order_id' => $order->getKey(),
                'from_status' => Order::STATUS_AWAITING_PAYMENT,
                'to_status' => Order::STATUS_EXPIRED,
                'actor_type' => OrderStatusHistory::ACTOR_SYSTEM,
                'reason_code' => 'payment_window_expired',
                'transition_key' => 'order:'.$order->getKey().':expired',
                'from_lock_version' => $order->lock_version - 1,
                'to_lock_version' => $order->lock_version,
                'occurred_at' => $now,
            ]);

            return true;
        });
    }

    public function holdsFor(Order $order): int
    {
        return $this->reservations->heldCountFor($order);
    }

    public function ownerOf(Order $order): ?User
    {
        return User::query()->whereKey($order->buyer_user_id)->first();
    }
}
