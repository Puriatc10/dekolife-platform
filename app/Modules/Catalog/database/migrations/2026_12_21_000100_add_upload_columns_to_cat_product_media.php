<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product gallery uploads: an uploaded image keeps the storage paths of the three re-encoded
 * renditions (original, medium, thumbnail), its pixel size for CLS-free rendering and the
 * cover flag. Rows that point at a URL (videos, demo seed images) leave these columns null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cat_product_media', function (Blueprint $table): void {
            $table->string('path', 500)->nullable()->after('url');
            $table->string('thumb_path', 500)->nullable()->after('path');
            $table->string('medium_path', 500)->nullable()->after('thumb_path');
            $table->unsignedSmallInteger('width')->nullable()->after('medium_path');
            $table->unsignedSmallInteger('height')->nullable()->after('width');
            $table->boolean('is_cover')->default(false)->after('sort_order');

            $table->index(['product_id', 'is_cover']);
        });
    }

    public function down(): void
    {
        Schema::table('cat_product_media', function (Blueprint $table): void {
            $table->dropIndex(['product_id', 'is_cover']);
            $table->dropColumn(['path', 'thumb_path', 'medium_path', 'width', 'height', 'is_cover']);
        });
    }
};
