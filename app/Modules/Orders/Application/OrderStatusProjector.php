<?php

declare(strict_types=1);

namespace App\Modules\Orders\Application;

use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;

/**
 * Parent order status is a read projection over its sub-orders, never a second source of truth.
 */
final class OrderStatusProjector
{
    /** @param array<int, string> $statuses */
    public function project(array $statuses): string
    {
        $statuses = array_values($statuses);

        if ($statuses === []) {
            return Order::STATUS_AWAITING_PAYMENT;
        }

        $unique = array_values(array_unique($statuses));

        if ($unique === [Order::STATUS_CANCELLED]) {
            return Order::STATUS_CANCELLED;
        }

        if ($unique === [Order::STATUS_EXPIRED]) {
            return Order::STATUS_EXPIRED;
        }

        if ($unique === [Order::STATUS_AWAITING_PAYMENT]) {
            return Order::STATUS_AWAITING_PAYMENT;
        }

        if ($unique === [SubOrder::STATUS_PAID]) {
            return Order::STATUS_PAID;
        }

        $active = array_values(array_filter(
            $statuses,
            static fn (string $status): bool => ! in_array($status, [SubOrder::STATUS_CANCELLED, SubOrder::STATUS_EXPIRED], true),
        ));

        if ($active === []) {
            return Order::STATUS_CANCELLED;
        }

        $hasCancelled = in_array(SubOrder::STATUS_CANCELLED, $statuses, true);
        $hasExpired = in_array(SubOrder::STATUS_EXPIRED, $statuses, true);
        $delivered = array_filter($active, static fn (string $s): bool => in_array($s, [SubOrder::STATUS_DELIVERED, 'completed'], true));
        $shipped = array_filter($active, static fn (string $s): bool => in_array($s, [SubOrder::STATUS_SHIPPED, SubOrder::STATUS_DELIVERED, 'completed'], true));
        $confirmed = array_filter($active, static fn (string $s): bool => in_array($s, [SubOrder::STATUS_CONFIRMED, 'preparing', 'ready_to_ship'], true));

        if ($hasCancelled) {
            return Order::STATUS_PARTIALLY_CANCELLED;
        }

        if (! $hasExpired && count($delivered) === count($active)) {
            return Order::STATUS_DELIVERED;
        }

        if ($delivered !== []) {
            return Order::STATUS_PARTIALLY_DELIVERED;
        }

        if (! $hasExpired && count($shipped) === count($active)) {
            return Order::STATUS_SHIPPED;
        }

        if ($shipped !== []) {
            return Order::STATUS_PARTIALLY_SHIPPED;
        }

        if (count($confirmed) === count($active)) {
            return Order::STATUS_PROCESSING;
        }

        return Order::STATUS_PROCESSING;
    }

    public function forOrder(Order $order): string
    {
        $statuses = SubOrder::query()
            ->where('order_id', $order->getKey())
            ->orderBy('id')
            ->pluck('status')
            ->all();

        return $this->project($statuses);
    }

    /** Recompute and persist the parent projection from the current child rows. */
    public function sync(Order $order): string
    {
        $status = $this->forOrder($order);

        if ($order->status !== $status) {
            $order->forceFill([
                'status' => $status,
                'updated_at' => now(),
            ])->save();
        }

        return $status;
    }
}
