<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Week 5 fulfilment: the simple sub-order status machine starts at `paid`, and a shipped
 * sub-order carries the manual waybill number (DEC-116 B6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ord_sub_orders', function (Blueprint $table): void {
            $table->string('waybill_number', 64)->nullable()->after('status');
        });

        DB::statement('ALTER TABLE ord_sub_orders DROP CHECK ck_ord_sub_orders_status');
        DB::statement("ALTER TABLE ord_sub_orders
            ADD CONSTRAINT ck_ord_sub_orders_status CHECK (status IN ('awaiting_payment','paid','awaiting_confirmation','confirmed','preparing','ready_to_ship','shipped','delivered','completed','cancelled','expired'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ord_sub_orders DROP CHECK ck_ord_sub_orders_status');
        DB::statement("ALTER TABLE ord_sub_orders
            ADD CONSTRAINT ck_ord_sub_orders_status CHECK (status IN ('awaiting_payment','awaiting_confirmation','confirmed','preparing','ready_to_ship','shipped','delivered','completed','cancelled','expired'))");

        Schema::table('ord_sub_orders', function (Blueprint $table): void {
            $table->dropColumn('waybill_number');
        });
    }
};
