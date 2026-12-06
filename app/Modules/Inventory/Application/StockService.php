<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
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
}
