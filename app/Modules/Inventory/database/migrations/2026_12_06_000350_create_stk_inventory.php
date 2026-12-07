<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouse stock per product/variant and an append-only change log (پیوست ۷ بند ۴:
 * «مدیریت انبار»; پیوست ۱۱ بند ۱; REQ-STK-001/002).
 *
 * `on_hand` and `reserved` are unsigned, so a negative balance is refused by the database as
 * well as by StockService — a report that subtracts stock can never read -3. Available stock
 * is always computed (`on_hand - reserved`), never stored.
 *
 * `variant_key` is a stored generated column (`coalesce(variant_id, 0)`) that exists only to
 * make the unique index work: MySQL treats every NULL as distinct, so a plain unique on
 * (product_id, variant_id, warehouse_id) would allow two product-level rows. With the generated
 * key, product-level stock (NULL variant) is unique in the database, not just by convention.
 *
 * Movements are never updated or deleted: a correction is a new row with the delta and the
 * resulting balance, which is what makes "why did stock drop?" answerable (REQ-STK-002
 * acceptance 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stk_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('stk_stock_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('cat_product_variants')->cascadeOnDelete();
            $table->unsignedBigInteger('variant_key')->virtualAs('coalesce(variant_id, 0)');
            $table->foreignId('warehouse_id')->constrained('stk_warehouses')->restrictOnDelete();
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'variant_key', 'warehouse_id']);
            $table->index(['warehouse_id', 'on_hand']);
        });

        Schema::create('stk_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_item_id')->constrained('stk_stock_items')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('cat_product_variants')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('stk_warehouses')->restrictOnDelete();
            $table->integer('delta');
            $table->string('reason_code', 24);                  // restock | correction | import | sale | return | reservation | release
            $table->string('reference', 64)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('on_hand_after');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'created_at']);
            $table->index('reason_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stk_stock_movements');
        Schema::dropIfExists('stk_stock_items');
        Schema::dropIfExists('stk_warehouses');
    }
};
