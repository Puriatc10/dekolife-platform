<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock reservations and the movement evidence that makes both counters auditable
 * (ADR-0013 §3/§6, docs/data/cart-orders-data-model.md §6).
 *
 * A reservation row is per order item and stock row, so `UNIQUE(order_item_id, stock_item_id)`
 * is what makes a replayed checkout command a no-op. `stk_stock_items.reserved` counts held
 * units only; `available = on_hand - reserved` is still computed, never stored.
 *
 * The movement table gains `reservation_id` and `reserved_after`, plus a unique index on a
 * non-null `reference` — the deterministic `reservation:{id}:hold` / `:release` keys that stop
 * a replay writing a second row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stk_stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_item_id')->constrained('stk_stock_items')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->foreignId('sub_order_id')->constrained('ord_sub_orders')->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained('ord_order_items')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 16);                       // held | committed | released | expired
            $table->dateTime('expires_at', 3);
            $table->dateTime('reserved_at', 3);
            $table->dateTime('committed_at', 3)->nullable();
            $table->dateTime('released_at', 3)->nullable();
            $table->string('release_reason_code', 32)->nullable();
            $table->string('idempotency_key', 128)->unique('uq_stk_stock_reservations_idempotency');
            $table->dateTime('updated_at', 3)->nullable();

            $table->unique(['order_item_id', 'stock_item_id'], 'uq_stk_stock_reservations_item_stock');
            $table->index(['status', 'expires_at', 'id'], 'ix_stk_stock_reservations_status_expiry');
            $table->index(['order_id', 'status'], 'ix_stk_stock_reservations_order_status');
        });

        Schema::table('stk_stock_movements', function (Blueprint $table): void {
            $table->foreignId('reservation_id')
                ->nullable()
                ->after('stock_item_id')
                ->constrained('stk_stock_reservations')
                ->restrictOnDelete();
            $table->unsignedInteger('reserved_after')->default(0)->after('on_hand_after');

            // MySQL treats NULLs as distinct, so unreferenced movements stay unconstrained
            // while a replayed `reservation:{id}:hold` is refused by the index.
            $table->unique('reference', 'uq_stk_stock_movements_reference');
        });

        DB::statement("ALTER TABLE stk_stock_reservations
            ADD CONSTRAINT ck_stk_stock_reservations_status CHECK (status IN ('held','committed','released','expired')),
            ADD CONSTRAINT ck_stk_stock_reservations_quantity_positive CHECK (quantity > 0)");

        // DEC-103: physical stock may never be corrected below units already held.
        DB::statement('ALTER TABLE stk_stock_items
            ADD CONSTRAINT ck_stk_stock_items_reserved_le_on_hand CHECK (on_hand >= reserved)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stk_stock_items DROP CONSTRAINT ck_stk_stock_items_reserved_le_on_hand');

        Schema::table('stk_stock_movements', function (Blueprint $table): void {
            $table->dropUnique('uq_stk_stock_movements_reference');
            $table->dropConstrainedForeignId('reservation_id');
            $table->dropColumn('reserved_after');
        });

        Schema::dropIfExists('stk_stock_reservations');
    }
};
