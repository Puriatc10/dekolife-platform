<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One explicit price per product per user level (پیوست ۷ بند ۴, پیوست ۳-۱ بند ۸; ADR-0011).
 *
 * `amount` is an integer number of Toman (ADR-0004) — never a decimal, never a float.
 * `discount_percent` is stored in whole percent and converted to basis points by the resolver,
 * so the display price, the "discounted" filter and the final amount all share one rounding.
 *
 * Role codes are strings, not a foreign key: `iam_roles` is data an admin can extend, and the
 * price table must accept a new level without a migration. The resolver validates the code
 * against RoleCode before writing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pri_product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->string('role_code', 16);
            $table->unsignedBigInteger('amount');
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'role_code']);
            $table->index(['role_code', 'amount']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pri_product_prices');
    }
};
