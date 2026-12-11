<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parent orders, one sub-order per seller, their items and the append-only state history
 * (docs/data/cart-orders-data-model.md §5, ADR-0012 §§1–6).
 *
 * The commercial evidence is immutable: `ord_order_items` copies the product title, SKU and the
 * resolved unit amount at placement, and `price_snapshot_json` records the rules that produced
 * it. A later catalogue or price edit never touches these rows, so an invoice reads snapshots,
 * not Pricing.
 *
 * Money columns are signed BIGINT integer Toman (ADR-0004); the non-negative CHECKs are what
 * make "no order total can go negative" a database fact rather than a service convention.
 * `wallet_applied_amount` / `deposit_amount` / `balance_due_amount` stay zero in this slice:
 * no payment, wallet or deposit path ships in week 3, and the columns exist so that invariant
 * `paid_amount + wallet_applied_amount <= grand_total_amount` is enforceable when it does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ord_orders', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique('uq_ord_orders_public_id');
            $table->string('order_number', 40)->unique('uq_ord_orders_order_number');
            $table->foreignId('cart_id')->unique('uq_ord_orders_cart')->constrained('crt_carts')->restrictOnDelete();
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('buyer_role_code', 16);
            $table->string('idempotency_key', 128);
            $table->char('quote_hash', 64);

            $table->string('status', 24);                 // ADR-0012 §1 initial parent values
            $table->string('payment_status', 24);
            $table->string('fulfilment_status', 16);
            $table->unsignedInteger('lock_version')->default(0);

            $table->char('currency', 3)->default('IRT');
            $table->bigInteger('items_subtotal_amount')->default(0);
            $table->bigInteger('promotion_discount_amount')->default(0);
            $table->bigInteger('coupon_discount_amount')->default(0);
            $table->bigInteger('loyalty_discount_amount')->default(0);
            $table->bigInteger('shipping_total_amount')->default(0);
            $table->bigInteger('tax_total_amount')->default(0);
            $table->bigInteger('grand_total_amount')->default(0);
            $table->bigInteger('paid_amount')->default(0);
            $table->bigInteger('refunded_amount')->default(0);
            $table->bigInteger('wallet_applied_amount')->default(0);
            $table->bigInteger('deposit_amount')->default(0);
            $table->bigInteger('balance_due_amount')->default(0);

            // No coupon, shipping or address path ships in this slice; the columns are the
            // additive seam for them (docs/mvp-scope.md §2).
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->string('coupon_code_snapshot', 64)->nullable();
            $table->json('address_snapshot_json')->nullable();

            $table->dateTime('placed_at', 3);
            $table->dateTime('expires_at', 3);
            $table->dateTime('paid_at', 3)->nullable();
            $table->dateTime('completed_at', 3)->nullable();
            $table->dateTime('cancelled_at', 3)->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->dateTime('updated_at', 3)->nullable();

            $table->unique(['buyer_user_id', 'idempotency_key'], 'uq_ord_orders_buyer_idempotency');
            $table->index(['buyer_user_id', 'status', 'placed_at', 'id'], 'ix_ord_orders_buyer_status_placed');
            $table->index(['status', 'expires_at'], 'ix_ord_orders_status_expiry');
        });

        Schema::create('ord_sub_orders', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique('uq_ord_sub_orders_public_id');
            $table->string('sub_order_number', 44)->unique('uq_ord_sub_orders_number');
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->foreignId('seller_user_id')->constrained('users')->restrictOnDelete();
            $table->string('seller_role_code', 16);
            $table->string('seller_name_snapshot', 160);
            $table->string('status', 24);
            $table->unsignedInteger('lock_version')->default(0);

            $table->char('currency', 3)->default('IRT');
            $table->bigInteger('goods_subtotal_amount')->default(0);
            $table->bigInteger('promotion_discount_amount')->default(0);
            $table->bigInteger('coupon_discount_amount')->default(0);
            $table->bigInteger('loyalty_discount_amount')->default(0);
            $table->bigInteger('shipping_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('total_amount')->default(0);

            $table->unsignedBigInteger('shipping_method_id')->nullable();
            $table->json('shipping_quote_json')->nullable();
            $table->dateTime('promised_ship_at', 3)->nullable();
            $table->dateTime('accept_deadline_at', 3)->nullable();   // snapshotted at payment
            $table->dateTime('confirmed_at', 3)->nullable();
            $table->dateTime('preparing_at', 3)->nullable();
            $table->dateTime('ready_at', 3)->nullable();
            $table->dateTime('shipped_at', 3)->nullable();
            $table->dateTime('delivered_at', 3)->nullable();
            $table->dateTime('completed_at', 3)->nullable();
            $table->dateTime('cancelled_at', 3)->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->dateTime('updated_at', 3)->nullable();

            $table->unique(['order_id', 'seller_user_id'], 'uq_ord_sub_orders_order_seller');
            $table->index(['seller_user_id', 'status', 'created_at', 'id'], 'ix_ord_sub_orders_seller_status');
            $table->index(['order_id', 'id'], 'ix_ord_sub_orders_order');
            $table->index(['status', 'accept_deadline_at', 'id'], 'ix_ord_sub_orders_status_deadline');
        });

        Schema::create('ord_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->foreignId('sub_order_id')->constrained('ord_sub_orders')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('cat_products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('cat_product_variants')->restrictOnDelete();
            $table->foreignId('seller_user_id')->constrained('users')->restrictOnDelete();

            $table->string('product_title_snapshot', 200);
            $table->string('variant_title_snapshot', 160)->nullable();
            $table->string('sku_snapshot', 64);
            $table->string('unit_label_snapshot', 32)->nullable();
            $table->json('attributes_snapshot_json')->nullable();

            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('source_price_id')->nullable();   // audit metadata only
            $table->string('price_role_code', 16);
            $table->boolean('is_price_fallback')->default(false);

            $table->char('currency', 3)->default('IRT');
            $table->bigInteger('catalog_unit_amount');
            $table->bigInteger('resolved_unit_amount');
            $table->bigInteger('line_subtotal_amount');
            $table->bigInteger('promotion_discount_amount')->default(0);
            $table->bigInteger('coupon_discount_amount')->default(0);
            $table->bigInteger('loyalty_discount_amount')->default(0);
            $table->bigInteger('line_total_amount');
            $table->bigInteger('tax_amount')->default(0);

            $table->json('price_snapshot_json');
            $table->dateTime('resolved_at', 3);
            $table->dateTime('created_at', 3)->useCurrent();

            $table->index(['order_id', 'id'], 'ix_ord_order_items_order');
            $table->index('sub_order_id', 'ix_ord_order_items_sub_order');
            $table->index('product_id', 'ix_ord_order_items_product');
        });

        Schema::create('ord_order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->foreignId('sub_order_id')->nullable()->constrained('ord_sub_orders')->restrictOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('actor_type', 16);              // buyer | supplier | admin | system
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason_code', 64)->nullable();
            $table->string('reason_text', 255)->nullable();
            $table->char('request_id', 26)->nullable();
            $table->string('transition_key', 128)->unique('uq_ord_order_status_history_transition');
            $table->unsignedInteger('from_lock_version')->nullable();
            $table->unsignedInteger('to_lock_version')->nullable();
            $table->json('metadata_json')->nullable();
            $table->dateTime('occurred_at', 3)->useCurrent();

            $table->index(['order_id', 'occurred_at', 'id'], 'ix_ord_order_status_history_order');
            $table->index(['sub_order_id', 'occurred_at', 'id'], 'ix_ord_order_status_history_sub_order');
        });

        // Enum columns are VARCHAR + CHECK, never MySQL ENUM (docs/data/database-conventions.md §6).
        DB::statement("ALTER TABLE ord_orders
            ADD CONSTRAINT ck_ord_orders_status CHECK (status IN ('awaiting_payment','paid','processing','partially_cancelled','partially_shipped','shipped','partially_delivered','delivered','completed','cancelled','expired')),
            ADD CONSTRAINT ck_ord_orders_payment_status CHECK (payment_status IN ('unpaid','paid','refund_pending','partially_refunded','refunded','partially_paid')),
            ADD CONSTRAINT ck_ord_orders_fulfilment_status CHECK (fulfilment_status IN ('unfulfilled','partial','fulfilled')),
            ADD CONSTRAINT ck_ord_orders_amounts_non_negative CHECK (
                items_subtotal_amount >= 0 AND promotion_discount_amount >= 0 AND coupon_discount_amount >= 0
                AND loyalty_discount_amount >= 0 AND shipping_total_amount >= 0 AND tax_total_amount >= 0
                AND grand_total_amount >= 0 AND paid_amount >= 0 AND refunded_amount >= 0
                AND wallet_applied_amount >= 0 AND deposit_amount >= 0 AND balance_due_amount >= 0
            )");

        DB::statement("ALTER TABLE ord_sub_orders
            ADD CONSTRAINT ck_ord_sub_orders_status CHECK (status IN ('awaiting_payment','awaiting_confirmation','confirmed','preparing','ready_to_ship','shipped','delivered','completed','cancelled','expired')),
            ADD CONSTRAINT ck_ord_sub_orders_amounts_non_negative CHECK (
                goods_subtotal_amount >= 0 AND promotion_discount_amount >= 0 AND coupon_discount_amount >= 0
                AND loyalty_discount_amount >= 0 AND shipping_amount >= 0 AND tax_amount >= 0 AND total_amount >= 0
            )");

        DB::statement('ALTER TABLE ord_order_items
            ADD CONSTRAINT ck_ord_order_items_quantity_positive CHECK (quantity > 0),
            ADD CONSTRAINT ck_ord_order_items_amounts_non_negative CHECK (
                catalog_unit_amount >= 0 AND resolved_unit_amount >= 0 AND line_subtotal_amount >= 0
                AND promotion_discount_amount >= 0 AND coupon_discount_amount >= 0
                AND loyalty_discount_amount >= 0 AND line_total_amount >= 0 AND tax_amount >= 0
            )');
    }

    public function down(): void
    {
        Schema::dropIfExists('ord_order_status_history');
        Schema::dropIfExists('ord_order_items');
        Schema::dropIfExists('ord_sub_orders');
        Schema::dropIfExists('ord_orders');
    }
};
