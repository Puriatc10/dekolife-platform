<?php

declare(strict_types=1);

use App\Modules\Catalog\Domain\Models\ProductMedia;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * The listing page must not issue a query per product: the same page with 3 and with 12 cards
 * costs the same number of queries (eager-loaded category, brand, media, one price query, one
 * stock query, one facet query). This is a regression gate, not a benchmark.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->supplier = catalogSupplier('09121230041');
    $this->category = catalogCategory('no-n-plus-one', null, 'بدون N+1');
    $this->brand = catalogBrand('brand-n1', 'برند گیت');
});

function makeCatalogProductWithMedia($test, int $index): void
{
    $product = catalogProduct(
        $test->supplier,
        ['name' => 'کالای شمارهٔ '.$index, 'brand_id' => $test->brand->id],
        ['consumer' => ['amount' => 100_000 + $index]],
        3,
        $test->category,
    );

    ProductMedia::query()->create([
        'product_id' => $product->id,
        'type' => ProductMedia::TYPE_IMAGE,
        'url' => 'https://cdn.example.test/'.$product->sku.'.jpg',
        'sort_order' => 0,
    ]);
}

function listingQueryCount($test): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $test->get('/catalog')->assertOk();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('keeps the listing query count constant as the page fills', function (): void {
    foreach (range(1, 3) as $index) {
        makeCatalogProductWithMedia($this, $index);
    }

    $withThree = listingQueryCount($this);

    foreach (range(4, 12) as $index) {
        makeCatalogProductWithMedia($this, $index);
    }

    $withTwelve = listingQueryCount($this);

    expect($withTwelve)->toBe($withThree)
        ->and($withTwelve)->toBeLessThanOrEqual(14);
});

it('loads prices for the page in one query and stock in one query', function (): void {
    foreach (range(1, 6) as $index) {
        makeCatalogProductWithMedia($this, $index);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get('/catalog')->assertOk();

    $queries = array_map(static fn (array $entry): string => $entry['query'], DB::getQueryLog());
    DB::disableQueryLog();

    // The join subqueries repeat the price table inside the listing statement (one per level),
    // and the resolver issues one lookup for the page — all constant, none per product.
    $priceQueries = array_values(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'pri_product_prices')));
    $stockQueries = array_values(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'stk_stock_items')));

    expect($priceQueries)->not->toBeEmpty()
        ->and(count($priceQueries))->toBeLessThanOrEqual(4)
        ->and($stockQueries)->toHaveCount(1);
});
