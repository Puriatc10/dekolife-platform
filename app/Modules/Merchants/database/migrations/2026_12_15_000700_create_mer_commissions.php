<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketer commission evidence (پیوست ۶ بند ۳): one pending record per paid attributed
 * supplier sub-order, plus a separate reversal posting when that sub-order is refunded.
 *
 * `UNIQUE(reference)` and `UNIQUE(sub_order_id, entry_type)` are what make a replayed
 * `OrderPaid` or a retried reversal post exactly once. The award row stays `pending`; the
 * reversal is a new row with a negative amount, never an edit of the original.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mer_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('ord_orders')->restrictOnDelete();
            $table->foreignId('sub_order_id')->constrained('ord_sub_orders')->restrictOnDelete();
            $table->foreignId('seller_user_id')->constrained('users')->restrictOnDelete();
            $table->bigInteger('amount');                       // signed: a reversal is negative
            $table->string('entry_type', 16);                   // award | reverse
            $table->string('status', 16)->default('pending');   // pending | reversed
            $table->unsignedInteger('rate_basis_points');
            $table->string('reference', 128)->unique('uq_mer_commissions_reference');
            $table->string('reason_code', 64);
            $table->dateTime('created_at', 3)->useCurrent();

            $table->unique(['sub_order_id', 'entry_type'], 'uq_mer_commissions_sub_order_type');
            $table->index(['marketer_user_id', 'created_at', 'id'], 'ix_mer_commissions_marketer_created');
            $table->index(['order_id', 'id'], 'ix_mer_commissions_order');
        });

        DB::statement("ALTER TABLE mer_commissions
            ADD CONSTRAINT ck_mer_commissions_entry_type CHECK (entry_type IN ('award','reverse')),
            ADD CONSTRAINT ck_mer_commissions_status CHECK (status IN ('pending','reversed')),
            ADD CONSTRAINT ck_mer_commissions_amount_non_zero CHECK (amount <> 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('mer_commissions');
    }
};
