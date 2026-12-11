<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The buyer's basket and its lines (docs/data/cart-orders-data-model.md §3).
 *
 * Everything a cart stores about money is an **advisory projection**: the display unit amount,
 * the totals and the quote hash are re-resolved server-side at checkout and are never the
 * source of an order's amount. No cart action reserves stock.
 *
 * `active_user_key` is a stored generated column that is the user id only while the cart is
 * active, so "one active cart per account" is a unique index rather than a convention — and a
 * converted or expired cart stays unique without blocking the next one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crt_carts', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique('uq_crt_carts_public_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('buyer_role_code', 16);
            $table->char('currency', 3)->default('IRT');

            // Advisory projection — display only, re-resolved at checkout.
            $table->unsignedInteger('items_count')->default(0);
            $table->bigInteger('subtotal_amount')->default(0);
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('shipping_amount')->default(0);
            $table->bigInteger('total_amount')->default(0);
            $table->char('quote_hash', 64)->nullable();
            $table->dateTime('quoted_at', 3)->nullable();

            $table->string('status', 16)->default('active');     // active | converted | expired
            $table->dateTime('last_activity_at', 3);
            $table->dateTime('expires_at', 3)->nullable();
            $table->unsignedBigInteger('converted_order_id')->nullable()->unique('uq_crt_carts_converted_order');
            $table->unsignedInteger('lock_version')->default(0);
            $table->dateTime('created_at', 3)->useCurrent();
            $table->dateTime('updated_at', 3)->nullable();

            $table->unsignedBigInteger('active_user_key')
                ->storedAs("IF(status = 'active', user_id, NULL)");
            $table->unique('active_user_key', 'uq_crt_carts_active_user');
            $table->index(['user_id', 'status', 'last_activity_at'], 'ix_crt_carts_user_status_activity');
            $table->index(['status', 'expires_at'], 'ix_crt_carts_status_expiry');
        });

        Schema::create('crt_cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained('crt_carts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('cat_products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('cat_product_variants')->restrictOnDelete();
            $table->foreignId('seller_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->bigInteger('display_unit_amount')->default(0);   // advisory
            $table->json('price_snapshot_json')->nullable();          // advisory
            $table->json('availability_snapshot_json')->nullable();   // advisory
            $table->dateTime('added_at', 3)->useCurrent();
            $table->dateTime('updated_at', 3)->nullable();

            // MySQL treats every NULL as distinct, so the generated key is what stops a
            // product-level line being duplicated through NULL semantics.
            $table->unsignedBigInteger('variant_key')->storedAs('COALESCE(variant_id, 0)');
            $table->unique(['cart_id', 'product_id', 'variant_key'], 'uq_crt_cart_items_line');
            $table->index('product_id', 'ix_crt_cart_items_product');
            $table->index('variant_id', 'ix_crt_cart_items_variant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crt_cart_items');
        Schema::dropIfExists('crt_carts');
    }
};
