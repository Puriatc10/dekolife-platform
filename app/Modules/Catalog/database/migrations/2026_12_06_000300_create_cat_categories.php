<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Category tree (پیوست ۲ بند ۳, پیوست ۷ بند ۴: «افزودن و حذف دسته‌بندی»).
 *
 * The tree is adjacency-list (`parent_id`) plus a materialised `path` ("/1/4/9/") and `depth`.
 * The path is what a category page uses to include its descendants in one indexed prefix
 * match (`path LIKE '/1/4/%'`), so the listing never needs a recursive query per request.
 * Depth is capped at three by CategoryService (REQ-CAT-003).
 *
 * `cat_category_slug_history` keeps every slug a category ever had, so a rename can redirect
 * the old URL instead of 404-ing shared links (REQ-CAT-003 acceptance 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cat_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('cat_categories')->restrictOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('name_fa', 160);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('depth')->default(0);
            $table->string('path', 255)->default('/');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
            $table->index('path');
        });

        Schema::create('cat_category_slug_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('cat_categories')->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cat_category_slug_history');
        Schema::dropIfExists('cat_categories');
    }
};
