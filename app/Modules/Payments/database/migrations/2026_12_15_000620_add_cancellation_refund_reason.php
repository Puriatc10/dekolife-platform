<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Week 5 exception path: cancelling a paid sub-order posts a `cancellation` refund. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE pay_refunds DROP CHECK ck_pay_refunds_reason');
        DB::statement("ALTER TABLE pay_refunds
            ADD CONSTRAINT ck_pay_refunds_reason CHECK (reason_code IN ('late_capture','mismatch','cancellation'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pay_refunds DROP CHECK ck_pay_refunds_reason');
        DB::statement("ALTER TABLE pay_refunds
            ADD CONSTRAINT ck_pay_refunds_reason CHECK (reason_code IN ('late_capture','mismatch'))");
    }
};
