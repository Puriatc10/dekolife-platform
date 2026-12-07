<?php

declare(strict_types=1);

use App\Shared\PersianText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The normalised search column behind REQ-CAT-002's search box.
 *
 * Keeping the display text untouched and indexing a folded copy is what lets "كتاب" match
 * "کتاب": normalising the stored name in place would have rewritten every product name in the
 * catalogue, which is not ours to change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cat_products', function (Blueprint $table): void {
            // NULL means "not indexed yet" (a row written outside the model); the model's
            // saving hook fills it, and the backfill below covers everything already stored.
            $table->text('search_text')->nullable()->after('short_description');
        });

        DB::table('cat_products')
            ->select(['id', 'name', 'short_description', 'sku'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('cat_products')->where('id', $row->id)->update([
                        'search_text' => PersianText::normalize(implode(' ', array_filter([
                            (string) ($row->name ?? ''),
                            (string) ($row->short_description ?? ''),
                            (string) ($row->sku ?? ''),
                        ]))),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('cat_products', function (Blueprint $table): void {
            $table->dropColumn('search_text');
        });
    }
};
