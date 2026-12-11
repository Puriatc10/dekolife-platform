<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Modules\Inventory\Domain\Exceptions\StockBelowReservedException;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Inventory\Domain\Models\Warehouse;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only writer of stock balances (REQ-STK-001/002, ADR-0010's neighbour in Inventory).
 *
 * Every change is a delta applied under a row lock and recorded as a movement with its reason.
 * `on_hand` is unsigned, so even a bug cannot persist a negative balance; this service adds the
 * domain refusal before the database has to.
 *
 * Replaying the same change is *not* silently idempotent — a caller that may retry (import,
 * order event) passes a `reference` and checks it first, or uses `setOnHand()` which computes
 * the delta from the current value.
 */
final class StockService
{
    public function adjust(
        int $productId,
        ?int $variantId,
        int $delta,
        string $reason,
        ?User $actor = null,
        ?int $warehouseId = null,
        ?string $reference = null,
        ?string $note = null,
    ): StockItem {
        if (! in_array($reason, StockMovement::REASONS, true)) {
            throw new InvalidArgumentException("Unknown stock reason [{$reason}].");
        }

        $warehouse = $warehouseId === null
            ? Warehouse::default()
            : Warehouse::query()->findOrFail($warehouseId);

        return DB::transaction(function () use ($productId, $variantId, $delta, $reason, $actor, $warehouse, $reference, $note): StockItem {
            $item = $this->lockOrCreate($productId, $variantId, (int) $warehouse->getKey());

            $next = $item->on_hand + $delta;

            if ($next < 0) {
                throw new DomainException('موجودی انبار نمی‌تواند منفی شود.');
            }

            $this->assertNotBelowReserved($item, $next);

            // A zero delta is a no-op: the second run of an import must not add a movement row.
            if ($delta !== 0) {
                $item->forceFill(['on_hand' => $next])->save();

                StockMovement::query()->create([
                    'stock_item_id' => $item->getKey(),
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'warehouse_id' => $warehouse->getKey(),
                    'delta' => $delta,
                    'reason_code' => $reason,
                    'reference' => $reference,
                    'note' => $note,
                    'actor_id' => $actor?->getKey(),
                    'on_hand_after' => $next,
                    'created_at' => now(),
                ]);
            }

            return $item->refresh();
        });
    }

    /**
     * Set the balance to an absolute value (import, admin correction). The delta is computed
     * from the locked row, so re-running an import with the same CSV writes no movement at all.
     */
    public function setOnHand(
        int $productId,
        ?int $variantId,
        int $target,
        string $reason = StockMovement::REASON_CORRECTION,
        ?User $actor = null,
        ?int $warehouseId = null,
        ?string $reference = null,
        ?string $note = null,
    ): StockItem {
        if ($target < 0) {
            throw new DomainException('موجودی انبار نمی‌تواند منفی شود.');
        }

        $warehouse = $warehouseId === null
            ? Warehouse::default()
            : Warehouse::query()->findOrFail($warehouseId);

        return DB::transaction(function () use ($productId, $variantId, $target, $reason, $actor, $warehouse, $reference, $note): StockItem {
            $item = $this->lockOrCreate($productId, $variantId, (int) $warehouse->getKey());
            $delta = $target - $item->on_hand;

            if ($delta === 0) {
                return $item;
            }

            $this->assertNotBelowReserved($item, $target);

            $item->forceFill(['on_hand' => $target])->save();

            StockMovement::query()->create([
                'stock_item_id' => $item->getKey(),
                'product_id' => $productId,
                'variant_id' => $variantId,
                'warehouse_id' => $warehouse->getKey(),
                'delta' => $delta,
                'reason_code' => $reason,
                'reference' => $reference,
                'note' => $note,
                'actor_id' => $actor?->getKey(),
                'on_hand_after' => $target,
                'created_at' => now(),
            ]);

            return $item->refresh();
        });
    }

    /**
     * Available units (on_hand − reserved) for a page of products, in one query (REQ-CAT-014).
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    public function availableByProduct(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return StockItem::query()
            ->whereIn('product_id', $productIds)
            ->selectRaw('product_id, SUM(on_hand) - SUM(reserved) as available')
            ->groupBy('product_id')
            ->pluck('available', 'product_id')
            ->map(static fn ($value): int => max(0, (int) $value))
            ->all();
    }

    public function availableFor(int $productId): int
    {
        return $this->availableByProduct([$productId])[$productId] ?? 0;
    }

    /** Create the row once, then re-read it under a lock: concurrent first writes must not race. */
    private function lockOrCreate(int $productId, ?int $variantId, int $warehouseId): StockItem
    {
        try {
            $item = StockItem::query()->firstOrCreate(
                ['product_id' => $productId, 'variant_id' => $variantId, 'warehouse_id' => $warehouseId],
                ['on_hand' => 0, 'reserved' => 0],
            );
        } catch (QueryException) {
            // Lost the insert race: the row exists, read it.
            $item = StockItem::query()
                ->where('product_id', $productId)
                ->where('variant_id', $variantId)
                ->where('warehouse_id', $warehouseId)
                ->firstOrFail();
        }

        return StockItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * DEC-103: physical stock may never be set below the units already held for unpaid buyers.
     *
     * The refusal names the offending holds, so the actor resolves them through the audited
     * cancellation/rebalance path instead of editing around the guard.
     */
    private function assertNotBelowReserved(StockItem $item, int $target): void
    {
        if ($target >= $item->reserved) {
            return;
        }

        $holds = StockReservation::query()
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

        throw new StockBelowReservedException($holds);
    }
}
