<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Category-defined attributes and their values — the EAV half of ADR-0010 (پیوست ۷ بند ۴:
 * «ایجاد ویژگی‌های محصول با پارامترهای متفاوت و فیلترینگ متفاوت»).
 *
 * A definition is scoped to one category, so the product form and the category sidebar read
 * the same rows. Values are typed into three columns instead of one string so a numeric filter
 * can use a B-tree: `value_num` is decimal(18,3) (a 0.75 mm film needs decimals, a price in
 * Toman does not — prices live in `pri_`), `value_text` is capped at 191 for a utf8mb4 index,
 * `value_bool` covers boolean filters.
 *
 * The unique index on (product_id, attribute_id) is the write contract: one value per attribute
 * per product, so `upsert` is safe and a filter cannot match a product twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_attributes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('cat_categories')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('label_fa', 120);
            $table->string('type', 16)->default('text');        // text | number | boolean | select
            $table->string('unit', 24)->nullable();
            $table->boolean('is_filterable')->default(false);
            $table->boolean('is_required')->default(false);
            $table->json('options')->nullable();                // select values
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category_id', 'code']);
            $table->index(['category_id', 'sort_order']);
        });

        Schema::create('cat_product_attribute_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained('cat_attributes')->cascadeOnDelete();
            $table->string('value_text', 191)->nullable();
            $table->decimal('value_num', 18, 3)->nullable();
            $table->boolean('value_bool')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'attribute_id']);
            $table->index(['attribute_id', 'value_num']);
            $table->index(['attribute_id', 'value_text']);
            $table->index(['attribute_id', 'value_bool']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_product_attribute_values');
        Schema::dropIfExists('cat_attributes');
    }
};
