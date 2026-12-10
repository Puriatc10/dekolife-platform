<?php

declare(strict_types=1);

use App\Modules\Catalog\Application\ProductQuery;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Pricing\Domain\Models\ProductPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * پیوست ۹ بند ۴: the initial-data import. The contract of the command is idempotency — a second
 * run over the same file leaves the same rows, the same prices and no extra stock movement.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->supplier = catalogSupplier('09121230071');

    $this->csv = tempnam(sys_get_temp_dir(), 'catalog-import-').'.csv';

    $handle = fopen($this->csv, 'wb');

    fputcsv($handle, [
        'type', 'key', 'parent', 'name_fa', 'name_en', 'category', 'brand', 'name', 'slug',
        'short_description', 'description', 'price_consumer', 'price_store', 'stock', 'status', 'supplier_mobile',
    ]);

    fputcsv($handle, ['category', 'finishing', '', 'پایان‌کار', '', '', '', '', '', '', '', '', '', '', '', '']);
    fputcsv($handle, ['category', 'paint', 'finishing', 'رنگ', '', '', '', '', '', '', '', '', '', '', '', '']);
    fputcsv($handle, ['brand', 'knauf', '', 'کناف', 'Knauf', '', '', '', '', '', '', '', '', '', '', '']);
    fputcsv($handle, [
        'product', 'SKU-IMPORT-1', '', '', '', 'paint', 'knauf', 'رنگ پایه کناف', 'knauf-base-paint',
        'توضیح کوتاه', 'توضیح کامل', '250000', '220000', '18', 'published', '09121230071',
    ]);

    fclose($handle);
});

afterEach(function (): void {
    @unlink($this->csv);
});

it('imports categories in tree order, brands and a product with prices and stock', function (): void {
    $this->artisan('catalog:import', ['file' => $this->csv])->assertExitCode(0);

    $finishing = Category::query()->where('slug', 'finishing')->firstOrFail();
    $paint = Category::query()->where('slug', 'paint')->firstOrFail();

    expect($paint->parent_id)->toBe($finishing->id)
        ->and($paint->path)->toBe($finishing->path.$paint->id.'/')
        ->and($paint->depth)->toBe(1);

    expect(Brand::query()->where('slug', 'knauf')->exists())->toBeTrue()
        ->and(Brand::query()->where('slug', 'knauf')->value('name_en'))->toBe('Knauf');

    $product = Product::query()->where('sku', 'SKU-IMPORT-1')->firstOrFail();

    expect($product->category_id)->toBe($paint->id)
        ->and($product->supplier_id)->toBe($this->supplier->id)
        ->and($product->status)->toBe(Product::STATUS_PUBLISHED)
        ->and($product->slug)->toBe('knauf-base-paint');

    expect(ProductPrice::query()->where('product_id', $product->id)->count())->toBe(2)
        ->and(ProductPrice::query()->where('product_id', $product->id)->where('role_code', 'consumer')->value('amount'))->toBe(250_000);

    $this->assertDatabaseHas('stk_stock_items', ['product_id' => $product->id, 'on_hand' => 18]);
});

it('is idempotent: a second run changes nothing and adds no stock movement', function (): void {
    $this->artisan('catalog:import', ['file' => $this->csv])->assertExitCode(0);

    $counts = [
        'categories' => Category::query()->count(),
        'brands' => Brand::query()->count(),
        'products' => Product::query()->count(),
        'prices' => ProductPrice::query()->count(),
        'movements' => StockMovement::query()->count(),
    ];

    $this->artisan('catalog:import', ['file' => $this->csv])->assertExitCode(0);

    expect(Category::query()->count())->toBe($counts['categories'])
        ->and(Brand::query()->count())->toBe($counts['brands'])
        ->and(Product::query()->count())->toBe($counts['products'])
        ->and(ProductPrice::query()->count())->toBe($counts['prices'])
        ->and(StockMovement::query()->count())->toBe($counts['movements']);
});

it('reports rows it cannot resolve instead of guessing', function (): void {
    $handle = fopen($this->csv, 'ab');
    fputcsv($handle, ['product', 'SKU-MISSING', '', '', '', 'no-such-category', '', 'کالای بی‌دسته', '', '', '', '1000', '', '1', 'published', '09121230071']);
    fclose($handle);

    $this->artisan('catalog:import', ['file' => $this->csv])
        ->expectsOutputToContain('رد شد')
        ->assertExitCode(1);

    expect(Product::query()->where('sku', 'SKU-MISSING')->exists())->toBeFalse();
});

it('does not write anything in dry-run mode', function (): void {
    $this->artisan('catalog:import', ['file' => $this->csv, '--dry-run' => true])->assertExitCode(0);

    expect(Category::query()->count())->toBe(0)
        ->and(Product::query()->count())->toBe(0)
        ->and(Brand::query()->count())->toBe(0);
});

it('keeps the search index in step when an import updates a product', function (): void {
    $this->artisan('catalog:import', ['file' => $this->csv])->assertExitCode(0);

    $product = Product::query()->where('sku', 'SKU-IMPORT-1')->firstOrFail();

    expect($product->search_text)->toContain('رنگ پایه کناف');

    // The client's next file spells the same name with an Arabic keyboard (ك، ي). The index
    // has to follow the row, not the spelling the first import happened to use.
    $handle = fopen($this->csv, 'wb');

    fputcsv($handle, [
        'type', 'key', 'parent', 'name_fa', 'name_en', 'category', 'brand', 'name', 'slug',
        'short_description', 'description', 'price_consumer', 'price_store', 'stock', 'status', 'supplier_mobile',
    ]);

    fputcsv($handle, ['category', 'finishing', '', 'پایان‌کار', '', '', '', '', '', '', '', '', '', '', '', '']);
    fputcsv($handle, ['category', 'paint', 'finishing', 'رنگ', '', '', '', '', '', '', '', '', '', '', '', '']);
    fputcsv($handle, ['brand', 'knauf', '', 'کناف', 'Knauf', '', '', '', '', '', '', '', '', '', '', '']);
    fputcsv($handle, [
        'product', 'SKU-IMPORT-1', '', '', '', 'paint', 'knauf', 'رنگ پايه كناف', 'knauf-base-paint',
        'توضیح کوتاه', 'توضیح کامل', '250000', '220000', '18', 'published', '09121230071',
    ]);

    fclose($handle);

    $this->artisan('catalog:import', ['file' => $this->csv])->assertExitCode(0);

    $product->refresh();

    expect($product->name)->toBe('رنگ پايه كناف')
        ->and($product->search_text)->toContain('رنگ پایه کناف')
        ->and($product->search_text)->not->toContain('كناف');

    $ids = app(ProductQuery::class)
        ->paginate(['q' => 'رنگ پایه'], RoleCode::Consumer, 10)
        ->pluck('id')
        ->map(static fn ($id): int => (int) $id)
        ->all();

    expect($ids)->toBe([$product->id]);
});
