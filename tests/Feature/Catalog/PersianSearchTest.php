<?php

declare(strict_types=1);

use App\Modules\Catalog\Application\ProductQuery;
use App\Modules\Catalog\Application\ProductService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * REQ-CAT-002: the search box has to find what a Persian user types, not what the supplier's
 * keyboard happened to emit. The realistic cases are all here: an Arabic keyboard (ك، ي), a
 * word stretched with tatweel, the ZWNJ that compound words carry, and the three digit sets.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier('09121230201');
    $this->category = catalogCategory('persian-search', null, 'جست‌وجوی فارسی');

    // Stored with an Arabic keyboard: ك and ي rather than ک and ی.
    $this->arabic = catalogProduct($this->supplier, [
        'name' => 'كتاب يادگاري',
        'short_description' => 'كتاب قديمي',
    ], ['consumer' => ['amount' => 100_000]], 1, $this->category);

    // Stored with the ZWNJ that "نیمه‌صنعتی" is normally written with.
    $this->zwnj = catalogProduct($this->supplier, [
        'name' => 'نیمه‌صنعتی',
    ], ['consumer' => ['amount' => 200_000]], 1, $this->category);

    // Stored with tatweel (کشیده) inside the word.
    $this->tatweel = catalogProduct($this->supplier, [
        'name' => 'کتـــاب هنر',
    ], ['consumer' => ['amount' => 300_000]], 1, $this->category);

    // Persian digits in the name, Latin digits in the next one.
    $this->persianDigits = catalogProduct($this->supplier, [
        'name' => 'مدل ۱۲۳',
    ], ['consumer' => ['amount' => 400_000]], 1, $this->category);

    $this->latinDigits = catalogProduct($this->supplier, [
        'name' => 'کد 456',
    ], ['consumer' => ['amount' => 500_000]], 1, $this->category);
});

/** @return array<int, int> */
function searchIds(string $term): array
{
    return app(ProductQuery::class)
        ->paginate(['q' => $term], RoleCode::Consumer, 20)
        ->pluck('id')
        ->map(static fn ($id): int => (int) $id)
        ->sort()
        ->values()
        ->all();
}

it('finds an Arabic-keyboard spelling typed with a Persian keyboard', function (): void {
    // Stored "كتاب يادگاري", searched "کتاب یادگاری".
    expect(searchIds('کتاب یادگاری'))->toBe([$this->arabic->id]);
});

it('finds the same product when the query carries the Arabic spelling and the index does not', function (): void {
    expect(searchIds('كتاب يادگاري'))->toBe([$this->arabic->id]);
});

it('treats the ZWNJ as optional on both sides', function (): void {
    // Stored with ZWNJ, searched as one word — and the reverse.
    expect(searchIds('نیمه‌صنعتی'))->toBe([$this->zwnj->id])
        ->and(searchIds('نیمهصنعتی'))->toBe([$this->zwnj->id]);
});

it('ignores tatweel inside a word', function (): void {
    expect(searchIds('کتاب'))->toBe([$this->arabic->id, $this->tatweel->id]);
});

it('matches Persian, Arabic-Indic and Latin digits interchangeably', function (): void {
    expect(searchIds('123'))->toBe([$this->persianDigits->id])
        ->and(searchIds('۱۲۳'))->toBe([$this->persianDigits->id])
        ->and(searchIds('٤٥٦'))->toBe([$this->latinDigits->id])
        ->and(searchIds('456'))->toBe([$this->latinDigits->id]);
});

it('still matches the SKU, case-insensitively, and keeps the display text untouched', function (): void {
    expect(searchIds(mb_strtolower($this->arabic->sku)))->toBe([$this->arabic->id]);

    // Folding happens in `search_text`; the name the buyer reads is byte-identical.
    expect(Product::query()->find($this->arabic->id)?->name)->toBe('كتاب يادگاري')
        ->and(Product::query()->find($this->zwnj->id)?->name)->toBe('نیمه‌صنعتی')
        ->and(Product::query()->find($this->tatweel->id)?->name)->toBe('کتـــاب هنر');
});

it('builds the index on create and on update', function (): void {
    $product = catalogProduct($this->supplier, [
        'name' => 'كتاب دست‌دوم',
    ], ['consumer' => ['amount' => 600_000]], 1, $this->category);

    expect(searchIds('کتاب دستدوم'))->toBe([$product->id]);

    app(ProductService::class)->update($product, [
        'category_id' => $this->category->id,
        'sku' => $product->sku,
        'name' => 'كتاب نو',
    ]);
    $product->refresh();

    expect(searchIds('کتاب نو'))->toBe([$product->id])
        ->and(searchIds('کتاب دستدوم'))->toBe([]);
});

it('does not match when the term is genuinely different', function (): void {
    expect(searchIds('یخچال'))->toBe([]);
});

it('does not index brand or category names, so renaming one cannot leave the index stale', function (): void {
    $brand = catalogBrand('search-brand', 'برند کناف');

    $product = catalogProduct($this->supplier, [
        'name' => 'کالای برنددار',
        'brand_id' => $brand->id,
    ], ['consumer' => ['amount' => 700_000]], 1, $this->category);

    // The brand name is not searchable: the index is built from the product's own columns.
    expect(searchIds('کناف'))->toBe([]);

    $before = $product->refresh()->search_text;

    $brand->update(['name_fa' => 'کناف نو']);

    expect($brand->refresh()->name_fa)->toBe('کناف نو')
        ->and(Product::query()->find($product->id)?->search_text)->toBe($before);
});
