<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only points ledger (BR-LOY-11): balances are derived with SUM(points), never stored
 * as a mutable counter, and a row is never updated or deleted.
 *
 * Week 3 uses it for one thing only — the balance that decides the 4 %/5 % next-invoice tier.
 * Accrual on a paid invoice, vesting and clawback belong to the payment slice; `source_type` /
 * `source_id` are the seam they will write through.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loy_point_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->bigInteger('points');                       // signed: a reversal is negative
            $table->string('entry_type', 32);                   // award | reverse | manual_adjust
            $table->string('reason_code', 64);
            $table->string('reference', 128)->unique();         // one economic event, one row
            $table->string('source_type', 64)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->dateTime('created_at', 3)->useCurrent();

            $table->index(['user_id', 'created_at', 'id'], 'ix_loy_point_entries_user_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loy_point_entries');
    }
};
