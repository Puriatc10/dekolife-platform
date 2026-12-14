<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderItem;
use DomainException;
use Illuminate\Support\Carbon;

/**
 * The only writer of `stk_stock_reservations` and of the `reserved` counter (ADR-0013).
 *
 * The whole point of this service is that a hold is **all-or-nothing across every stock row of
 * a checkout**, and that two buyers racing for the last unit cannot both win:
 *
 * 1. Requested quantities are aggregated by stock row, so two cart lines drawing on the same
 *    row are checked together.
 * 2. The ids are sorted numerically and locked with `SELECT … FOR UPDATE` **ascending**, so
 *    every checkout takes rows in the same order and a multi-supplier cart cannot deadlock
 *    against itself or a concurrent one (ADR-0013 §2 step 3, RV-03/RV-08).
 * 3. Each row is re-read under its lock and `on_hand - reserved >= requested` is checked. A
 *    buyer who lost the race reads the winner's committed `reserved` and is refused — the
 *    check is never made on a stale read taken before the lock.
 * 4. Only then are the reservations inserted and `reserved` incremented, inside the caller's
 *    transaction, with one movement row per reservation carrying a deterministic reference.
 */
final class ReservationService
{
    /**
     * Hold every requested unit for one checkout, or hold nothing.
     *
     * @param  array<int, array{order_item: OrderItem, product_id: int, variant_id: int|null, quantity: int}>  $lines
     *
     * @throws InsufficientStockException when any row is short — nothing is written
     */
    public function reserveForCheckout(Order $order, array $lines, Carbon $expiresAt): void
    {
        $requested = $this->aggregate($lines);
        $stockItems = $this->lockAscending(array_keys($requested));

        $short = [];

        foreach ($requested as $stockItemId => $quantity) {
            $item = $stockItems[$stockItemId] ?? null;

            if ($item === null || $item->available() < $quantity) {
                $short[] = [
                    'stock_item_id' => $stockItemId,
                    'requested' => $quantity,
                    'available' => $item?->available() ?? 0,
                ];
            }
        }

        if ($short !== []) {
            throw new InsufficientStockException($this->describeShortages($lines, $stockItems));
        }

        $reservedAt = now();

        foreach ($lines as $line) {
            $stockItem = $this->resolveStockItem($stockItems, $line['product_id'], $line['variant_id']);

            if ($stockItem === null) {
                // Unreachable: a missing row was already collected as a shortage above.
                throw new InsufficientStockException($this->describeShortages($lines, $stockItems));
            }

            $reservation = StockReservation::query()->create([
                'stock_item_id' => $stockItem->getKey(),
                'order_id' => $order->getKey(),
                'sub_order_id' => $line['order_item']->sub_order_id,
                'order_item_id' => $line['order_item']->getKey(),
                'quantity' => $line['quantity'],
                'status' => StockReservation::STATUS_HELD,
                'expires_at' => $expiresAt,
                'reserved_at' => $reservedAt,
                'idempotency_key' => 'order:'.$order->getKey().':item:'.$line['order_item']->getKey(),
                'updated_at' => $reservedAt,
            ]);

            $next = $stockItem->reserved + $line['quantity'];

            $stockItem->forceFill(['reserved' => $next])->save();

            StockMovement::query()->create([
                'stock_item_id' => $stockItem->getKey(),
                'reservation_id' => $reservation->getKey(),
                'product_id' => $stockItem->product_id,
                'variant_id' => $stockItem->variant_id,
                'warehouse_id' => $stockItem->warehouse_id,
                'delta' => 0,                                     // a hold moves no physical units
                'reason_code' => StockMovement::REASON_RESERVATION,
                'reference' => 'reservation:'.$reservation->getKey().':hold',
                'note' => 'رزرو در تسویه‌حساب',
                'actor_id' => $order->buyer_user_id,
                'on_hand_after' => $stockItem->on_hand,
                'reserved_after' => $next,
                'created_at' => $reservedAt,
            ]);
        }
    }

    /**
     * Release every held reservation of an unpaid order, as one transaction.
     *
     * Called by the expiry scheduler and by buyer cancellation; both go through the same
     * command so there is no second releaser racing it (ADR-0013 §6). A terminal reservation
     * is skipped, so a replay is a no-op that writes no movement.
     */
    public function releaseForOrder(Order $order, string $reason): void
    {
        // The ladder is stock rows ascending, then reservations ascending (ADR-0013 §2/§6).
        // Locking the stock row of each reservation in reservation-insert order would take a
        // multi-supplier order's rows in cart order and can invert against a concurrent
        // checkout — the very deadlock the ascending rule exists to prevent.
        //
        // The id snapshot below is stable because both callers (cancel, expiry) already hold the
        // `ord_orders` row lock, and reservations are only ever inserted by the checkout that
        // created the order.
        $stockItemIds = StockReservation::query()
            ->where('order_id', $order->getKey())
            ->where('status', StockReservation::STATUS_HELD)
            ->distinct()
            ->pluck('stock_item_id')
            ->map(static fn ($id): int => (int) $id)
            ->sort(SORT_NUMERIC)
            ->values()
            ->all();

        $stockRows = [];

        foreach ($stockItemIds as $stockItemId) {
            $item = StockItem::query()->whereKey($stockItemId)->lockForUpdate()->first();

            if ($item !== null) {
                $stockRows[$stockItemId] = $item;
            }
        }

        $reservations = StockReservation::query()
            ->where('order_id', $order->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($reservations as $reservation) {
            if (! $reservation->isHeld()) {
                continue;
            }

            $stockItem = $stockRows[(int) $reservation->stock_item_id] ?? null;

            if ($stockItem === null) {
                continue;
            }

            $next = max(0, $stockItem->reserved - $reservation->quantity);

            $stockItem->forceFill(['reserved' => $next])->save();

            $reservation->forceFill([
                'status' => $reason === StockReservation::RELEASE_EXPIRED
                    ? StockReservation::STATUS_EXPIRED
                    : StockReservation::STATUS_RELEASED,
                'released_at' => now(),
                'release_reason_code' => $reason,
                'updated_at' => now(),
            ])->save();

            StockMovement::query()->create([
                'stock_item_id' => $stockItem->getKey(),
                'reservation_id' => $reservation->getKey(),
                'product_id' => $stockItem->product_id,
                'variant_id' => $stockItem->variant_id,
                'warehouse_id' => $stockItem->warehouse_id,
                'delta' => 0,
                'reason_code' => StockMovement::REASON_RELEASE,
                'reference' => 'reservation:'.$reservation->getKey().':release',
                'note' => $reason === StockReservation::RELEASE_EXPIRED
                    ? 'آزادسازی به علت انقضای مهلت پرداخت'
                    : 'آزادسازی به علت لغو سفارش',
                'actor_id' => $order->buyer_user_id,
                'on_hand_after' => $stockItem->on_hand,
                'reserved_after' => $next,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Commit every held reservation of a paid order: the goods physically leave the warehouse.
     *
     * `on_hand` and `reserved` both fall by the held quantity, so `on_hand >= reserved` stays
     * true and the sale is evidence, not a counter guess. Rows are locked on the same ladder
     * as checkout and release — stock ids ascending, then reservations ascending — because the
     * capture command holds the parent order lock and races the expiry sweep.
     *
     * Called only after the payment lock confirmed this capture is the one being applied, so a
     * replay never reaches here; a reservation that is no longer `held` is skipped rather than
     * deducted twice, and the movement reference `reservation:{id}:commit` is unique.
     */
    public function commitForOrder(Order $order): void
    {
        $stockItemIds = StockReservation::query()
            ->where('order_id', $order->getKey())
            ->distinct()
            ->pluck('stock_item_id')
            ->map(static fn ($id): int => (int) $id)
            ->sort(SORT_NUMERIC)
            ->values()
            ->all();

        $stockRows = $this->lockAscending($stockItemIds);

        $reservations = StockReservation::query()
            ->where('order_id', $order->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($reservations as $reservation) {
            if (! $reservation->isHeld()) {
                continue;
            }

            $stockItem = $stockRows[(int) $reservation->stock_item_id] ?? null;

            if ($stockItem === null) {
                throw new DomainException('ردیف موجودی این رزرو پیدا نشد.');
            }

            $onHand = $stockItem->on_hand - $reservation->quantity;
            $reserved = $stockItem->reserved - $reservation->quantity;

            if ($onHand < 0 || $reserved < 0) {
                throw new DomainException('ثبت فروش نمی‌تواند موجودی انبار را منفی کند.');
            }

            $stockItem->forceFill(['on_hand' => $onHand, 'reserved' => $reserved])->save();

            $reservation->forceFill([
                'status' => StockReservation::STATUS_COMMITTED,
                'committed_at' => now(),
                'updated_at' => now(),
            ])->save();

            StockMovement::query()->create([
                'stock_item_id' => $stockItem->getKey(),
                'reservation_id' => $reservation->getKey(),
                'product_id' => $stockItem->product_id,
                'variant_id' => $stockItem->variant_id,
                'warehouse_id' => $stockItem->warehouse_id,
                'delta' => -$reservation->quantity,
                'reason_code' => StockMovement::REASON_SALE,
                'reference' => 'reservation:'.$reservation->getKey().':commit',
                'note' => 'ثبت فروش پس از پرداخت',
                'actor_id' => $order->buyer_user_id,
                'on_hand_after' => $onHand,
                'reserved_after' => $reserved,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Whether every reservation of the order is still `held` — the capture's eligibility check.
     *
     * An order with no reservations is not live either: without a hold there is nothing to
     * commit, so the money is a late capture and is refunded.
     */
    public function allHeldFor(Order $order): bool
    {
        $total = StockReservation::query()->where('order_id', $order->getKey())->count();

        if ($total === 0) {
            return false;
        }

        return StockReservation::query()
            ->where('order_id', $order->getKey())
            ->where('status', StockReservation::STATUS_HELD)
            ->count() === $total;
    }

    /**
     * The `on_hand >= reserved` guard DEC-103 requires of every stock correction.
     *
     * `StockService` owns the counter and already refuses a correction below the held units;
     * this method is the query a caller uses to answer "which orders are holding this row?"
     * before it writes.
     *
     * @return array<int, array<string, int|null|string>>
     */
    public function holdsOn(int $productId, ?int $variantId): array
    {
        $item = StockItem::query()
            ->where('product_id', $productId)
            ->where(static function ($q) use ($variantId): void {
                $variantId === null ? $q->whereNull('variant_id') : $q->where('variant_id', $variantId);
            })
            ->first();

        return $item === null ? [] : $this->describeHolds($item);
    }

    /**
     * @param  array<int, array{order_item: OrderItem, product_id: int, variant_id: int|null, quantity: int}>  $lines
     * @return array<int, int> requested units keyed by stock row id
     */
    private function aggregate(array $lines): array
    {
        $ids = $this->stockItemIds($lines);
        $requested = [];

        foreach ($lines as $line) {
            $key = $line['product_id'].':'.($line['variant_id'] ?? 0);
            $stockItemId = $ids[$key] ?? null;

            if ($stockItemId === null) {
                // No stock row means unavailable; checkout must not create one (ADR-0013 §2).
                continue;
            }

            $requested[$stockItemId] = ($requested[$stockItemId] ?? 0) + $line['quantity'];
        }

        return $requested;
    }

    /**
     * @param  array<int, array{order_item: OrderItem, product_id: int, variant_id: int|null, quantity: int}>  $lines
     * @return array<string, int>
     */
    private function stockItemIds(array $lines): array
    {
        $productIds = array_values(array_unique(array_map(
            static fn (array $line): int => $line['product_id'],
            $lines,
        )));

        $rows = StockItem::query()->whereIn('product_id', $productIds)->get();

        $ids = [];

        foreach ($rows as $row) {
            $ids[$row->product_id.':'.($row->variant_id ?? 0)] = (int) $row->getKey();
        }

        return $ids;
    }

    /**
     * Lock the rows ascending by id — the ladder's stock rung (ADR-0013 §2).
     *
     * @param  array<int, int>  $ids
     * @return array<int, StockItem> keyed by stock row id
     */
    private function lockAscending(array $ids): array
    {
        $sorted = array_values(array_unique($ids));
        sort($sorted, SORT_NUMERIC);

        $locked = [];

        foreach ($sorted as $id) {
            $item = StockItem::query()->whereKey($id)->lockForUpdate()->first();

            if ($item !== null) {
                $locked[$id] = $item;
            }
        }

        return $locked;
    }

    /**
     * @param  array<int, StockItem>  $stockItems
     */
    private function resolveStockItem(array $stockItems, int $productId, ?int $variantId): ?StockItem
    {
        foreach ($stockItems as $item) {
            if ((int) $item->product_id === $productId && ($item->variant_id === null ? null : (int) $item->variant_id) === $variantId) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{order_item: OrderItem, product_id: int, variant_id: int|null, quantity: int}>  $lines
     * @param  array<int, StockItem>  $stockItems
     * @return array<int, array<string, int|null>>
     */
    private function describeShortages(array $lines, array $stockItems): array
    {
        $described = [];

        foreach ($lines as $line) {
            $stockItem = $this->resolveStockItem($stockItems, $line['product_id'], $line['variant_id']);

            $available = $stockItem?->available() ?? 0;

            if ($available >= $line['quantity']) {
                continue;
            }

            $described[] = [
                'order_item_id' => (int) $line['order_item']->getKey(),
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'],
                'requested' => $line['quantity'],
                'available' => $available,
            ];
        }

        return $described;
    }

    /** @return array<int, array<string, int|null|string>> */
    private function describeHolds(StockItem $item): array
    {
        return StockReservation::query()
            ->where('stock_item_id', $item->getKey())
            ->where('status', StockReservation::STATUS_HELD)
            ->orderBy('id')
            ->get()
            ->map(static fn (StockReservation $reservation): array => [
                'reservation_id' => (int) $reservation->getKey(),
                'order_id' => (int) $reservation->order_id,
                'sub_order_id' => (int) $reservation->sub_order_id,
                'quantity' => (int) $reservation->quantity,
                'expires_at' => $reservation->expires_at->toIso8601String(),
            ])
            ->all();
    }

    public function heldCountFor(Order $order): int
    {
        return StockReservation::query()
            ->where('order_id', $order->getKey())
            ->where('status', StockReservation::STATUS_HELD)
            ->count();
    }
}
