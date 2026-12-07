<?php

declare(strict_types=1);

use App\Modules\Catalog\Application\CategoryService;
use App\Modules\Catalog\Application\ListingFilters;
use App\Modules\Catalog\Application\ProductQuery;
use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

/*
 * REQ-CAT-002: the five filters (price, brand, stock, rating, discounted), the attribute
 * filters of REQ-CAT-006, sorting, search and pagination — each alone and combined, asserted
 * on the ids the query returns rather than on rendered markup.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier('09121230031');
    $this->category = catalogCategory('finishing', null, 'پایان‌کار');
    catalogAttribute($this->category, 'thickness', Attribute::TYPE_NUMBER, ['unit' => 'mm']);

    $this->brandX = catalogBrand('brand-x', 'برند ایکس');
    $this->brandY = catalogBrand('brand-y', 'برند وای');

    $this->cheap = catalogProduct(
        $this->supplier,
        ['name' => 'کالای ارزان', 'brand_id' => $this->brandX->id, 'rating_avg' => 4.5, 'rating_count' => 3],
        ['consumer' => ['amount' => 100_000, 'discount_percent' => 10]],
        5,
        $this->category,
        ['thickness' => 8],
    );

    $this->mid = catalogProduct(
        $this->supplier,
        ['name' => 'کالای میانه', 'brand_id' => $this->brandY->id, 'rating_avg' => 3.0, 'rating_count' => 1],
        ['consumer' => ['amount' => 200_000]],
        0,
        $this->category,
        ['thickness' => 12],
    );

    $this->expensive = catalogProduct(
        $this->supplier,
        ['name' => 'کالای گران', 'brand_id' => $this->brandX->id, 'rating_avg' => 5.0, 'rating_count' => 9],
        ['consumer' => ['amount' => 300_000, 'discount_percent' => 5]],
        2,
        $this->category,
        ['thickness' => 15],
    );
});

/** @param  array<string, mixed>  $query */
function listingIds(array $query, ?Category $category = null): array
{
    $request = Request::create('/catalog', 'GET', $query);
    $filters = ListingFilters::fromRequest($request, $category);

    return app(ProductQuery::class)
        ->paginate($filters, RoleCode::Consumer, 12)
        ->pluck('id')
        ->map(static fn ($id): int => (int) $id)
        ->sort()
        ->values()
        ->all();
}

it('filters by brand', function (): void {
    expect(listingIds(['brand' => ['brand-x']]))->toBe([$this->cheap->id, $this->expensive->id]);
});

it('filters by price range on the resolved price', function (): void {
    expect(listingIds(['price_max' => 250_000]))->toBe([$this->cheap->id, $this->mid->id])
        ->and(listingIds(['price_min' => 250_000]))->toBe([$this->expensive->id]);
});

it('filters by availability, reflecting stock minus reservations', function (): void {
    expect(listingIds(['in_stock' => 1]))->toBe([$this->cheap->id, $this->expensive->id]);

    // Reserve everything on the expensive product: it leaves the in-stock set.
    DB::table('stk_stock_items')->where('product_id', $this->expensive->id)->update(['reserved' => 2]);

    expect(listingIds(['in_stock' => 1]))->toBe([$this->cheap->id]);
});

it('filters by rating and by discount', function (): void {
    expect(listingIds(['rating_min' => 4]))->toBe([$this->cheap->id, $this->expensive->id])
        ->and(listingIds(['discounted' => 1]))->toBe([$this->cheap->id, $this->expensive->id]);
});

it('filters on a numeric category attribute as a range', function (): void {
    expect(listingIds(['attr' => ['thickness' => ['min' => 10]]]))->toBe([$this->mid->id, $this->expensive->id])
        ->and(listingIds(['attr' => ['thickness' => ['min' => 9, 'max' => 13]]]))->toBe([$this->mid->id]);
});

it('combines filters with AND', function (): void {
    $combined = listingIds([
        'brand' => ['brand-x'],
        'in_stock' => 1,
        'discounted' => 1,
        'attr' => ['thickness' => ['min' => 10]],
    ]);

    expect($combined)->toBe([$this->expensive->id]);
});

it('sorts by price ascending and descending, nulls last', function (): void {
    $ascending = app(ProductQuery::class)
        ->paginate(['sort' => 'price_asc'], RoleCode::Consumer, 12)
        ->pluck('id')->all();

    $descending = app(ProductQuery::class)
        ->paginate(['sort' => 'price_desc'], RoleCode::Consumer, 12)
        ->pluck('id')->all();

    expect($ascending)->toBe([$this->cheap->id, $this->mid->id, $this->expensive->id])
        ->and($descending)->toBe([$this->expensive->id, $this->mid->id, $this->cheap->id]);
});

it('searches name and sku and paginates', function (): void {
    expect(listingIds(['q' => 'گران']))->toBe([$this->expensive->id])
        ->and(listingIds(['q' => $this->mid->sku]))->toBe([$this->mid->id]);

    $page = app(ProductQuery::class)->paginate([], RoleCode::Consumer, 2);
    expect($page->count())->toBe(2)
        ->and($page->total())->toBe(3)
        ->and($page->lastPage())->toBe(2);
});

it('serves the filtered result set through the HTML page and keeps the URL shareable', function (): void {
    $this->get('/catalog?brand[]=brand-x&in_stock=1&sort=price_desc')
        ->assertOk()
        ->assertSee('کالای گران')
        ->assertSee('کالای ارزان')
        ->assertDontSee('کالای میانه');
});

it('redirects an old category slug to the current one', function (): void {
    $category = catalogCategory('old-slug', null, 'دستهٔ تغییرنام');

    app(CategoryService::class)
        ->update($category, ['slug' => 'new-slug']);

    $this->get('/catalog/old-slug')
        ->assertRedirect(route('catalog.category', 'new-slug'));
});
