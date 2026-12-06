<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products, their media, technical specs and variants (پیوست ۷ بند ۴, پیوست ۲ بند ۴,
 * پیوست ۱۱ بند ۱).
 *
 * `sku` is the import's natural key (idempotent upsert) and `slug` is the public URL. The
 * supplier owns the product: `supplier_id` is the ownership scope every supplier query filters
 * on — a product is never resolved by id alone in that panel.
 *
 * Ratings are columns from day one because the category page filters and sorts on them
 * (REQ-CAT-002); reviews themselves belong to Phase 7 and write these two columns later.
 *
 * Media keeps images and videos in one table with a `type`, so the gallery is one ordered
 * query and a video has the same ordering as a photo (REQ-CAT-013). Specs are display-only
 * key/value rows (ADR-0010), not filterable attributes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('cat_categories')->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('cat_brands')->nullOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('slug', 160)->unique();
            $table->string('name', 200);
            $table->string('short_description', 500)->nullable();
            $table->longText('description')->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestamps();

            $table->index(['category_id', 'status']);
            $table->index(['brand_id', 'status']);
            $table->index(['status', 'published_at']);
            $table->index(['status', 'rating_avg']);
            $table->index('supplier_id');
        });

        Schema::create('cat_product_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->string('type', 8)->default('image');       // image | video
            $table->string('url', 500);
            $table->string('poster_url', 500)->nullable();      // required for video by the form
            $table->string('alt', 200)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('cat_product_specs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->string('label', 120);
            $table->string('value', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('cat_product_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('cat_products')->cascadeOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('title', 160);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_product_variants');
        Schema::dropIfExists('cat_product_specs');
        Schema::dropIfExists('cat_product_media');
        Schema::dropIfExists('cat_products');
    }
};
