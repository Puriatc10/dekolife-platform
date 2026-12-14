<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment intents, callback receipts, refund postings and the fake gateway's ledger
 * (ADR-0014 §§1–7, DEC-112, docs/mvp-scope.md §2).
 *
 * The two uniqueness rules that carry the money safety:
 *
 * - `pay_payments.reference` is unique, so a callback can always resolve exactly one intent;
 * - `pay_payments.gateway_reference` is unique, so one bank transaction can never fund two
 *   local payments (NULLs are distinct, so an unbound payment is unconstrained);
 * - `pay_refunds.payment_id` is unique, so two jobs cannot double-refund one payment.
 *
 * `pay_fake_captures` stands in for the bank's own ledger when the fake driver is active; it
 * is written only by the simulator, never by a callback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_payments', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique('uq_pay_payments_public_id');
            $table->string('reference', 64)->unique('uq_pay_payments_reference');
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->foreignId('buyer_user_id')->constrained('users')->restrictOnDelete();
            $table->string('gateway_key', 32);
            $table->char('currency', 3)->default('IRT');
            $table->bigInteger('amount');
            $table->string('authority', 191)->nullable();
            $table->string('gateway_reference', 191)->nullable();
            $table->string('status', 16)->default('initiated');
            $table->string('application_status', 16)->default('unapplied');
            $table->bigInteger('captured_amount')->nullable();
            $table->string('idempotency_key', 128);
            $table->string('redirect_url', 2048)->nullable();
            $table->dateTime('initiated_at', 3);
            $table->dateTime('captured_at', 3)->nullable();
            $table->dateTime('expires_at', 3)->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->dateTime('updated_at', 3)->nullable();

            $table->unique(['order_id', 'idempotency_key'], 'uq_pay_payments_order_idempotency');
            $table->unique(['gateway_key', 'authority'], 'uq_pay_payments_gateway_authority');
            $table->unique('gateway_reference', 'uq_pay_payments_gateway_reference');
            $table->index(['buyer_user_id', 'status', 'id'], 'ix_pay_payments_buyer_status');
            $table->index(['order_id', 'id'], 'ix_pay_payments_order');
        });

        Schema::create('pay_callbacks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained('pay_payments')->restrictOnDelete();
            $table->string('reference', 64)->nullable();
            $table->char('payload_hash', 64);
            $table->string('result', 24);
            $table->string('source', 16)->default('callback');
            $table->json('redacted_json')->nullable();
            $table->dateTime('received_at', 3)->useCurrent();

            $table->index(['payment_id', 'id'], 'ix_pay_callbacks_payment');
        });

        Schema::create('pay_refunds', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique('uq_pay_refunds_public_id');
            $table->foreignId('payment_id')->unique('uq_pay_refunds_payment')->constrained('pay_payments')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->bigInteger('amount');
            $table->string('reason_code', 32);
            $table->string('status', 16)->default('requested');
            $table->string('reference', 64)->unique('uq_pay_refunds_reference');
            $table->dateTime('requested_at', 3);
            $table->dateTime('processed_at', 3)->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->dateTime('updated_at', 3)->nullable();
        });

        Schema::create('pay_fake_captures', function (Blueprint $table): void {
            $table->id();
            $table->string('reference', 64)->unique('uq_pay_fake_captures_reference');
            $table->bigInteger('amount');
            $table->char('currency', 3)->default('IRT');
            $table->string('gateway_reference', 191)->unique('uq_pay_fake_captures_gateway_reference');
            $table->dateTime('captured_at', 3);
            $table->dateTime('refunded_at', 3)->nullable();
        });

        DB::statement("ALTER TABLE pay_payments
            ADD CONSTRAINT ck_pay_payments_status CHECK (status IN ('initiated','pending','captured','mismatch','failed')),
            ADD CONSTRAINT ck_pay_payments_application_status CHECK (application_status IN ('unapplied','applied','late_capture')),
            ADD CONSTRAINT ck_pay_payments_amount_positive CHECK (amount > 0),
            ADD CONSTRAINT ck_pay_payments_captured_amount_positive CHECK (captured_amount IS NULL OR captured_amount > 0)");

        DB::statement("ALTER TABLE pay_callbacks
            ADD CONSTRAINT ck_pay_callbacks_result CHECK (result IN ('applied','duplicate','late_capture','mismatch','rejected','unknown'))");

        DB::statement("ALTER TABLE pay_refunds
            ADD CONSTRAINT ck_pay_refunds_amount_positive CHECK (amount > 0),
            ADD CONSTRAINT ck_pay_refunds_status CHECK (status IN ('requested','completed','pending_manual','failed')),
            ADD CONSTRAINT ck_pay_refunds_reason CHECK (reason_code IN ('late_capture','mismatch'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_fake_captures');
        Schema::dropIfExists('pay_refunds');
        Schema::dropIfExists('pay_callbacks');
        Schema::dropIfExists('pay_payments');
    }
};
