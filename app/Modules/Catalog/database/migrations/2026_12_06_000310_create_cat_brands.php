<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brands (پیوست ۲ بند ۳: the brand filter; پیوست ۷ بند ۴: product form fields).
 *
 * A brand is global, not per supplier: the same «کناف» must be one filter value whether the
 * product comes from supplier A or B. `slug` is the natural key the CSV import upserts on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_brands', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name_fa', 160);
            $table->string('name_en', 160)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'name_fa']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_brands');
    }
};
