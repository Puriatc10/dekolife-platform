<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/*
 * REQ-CAT-002 / ADR-0011: the price sort and the price-range filter are evaluated on the
 * viewer's own level and on nothing else. Ordering is the sharpest leak there is — a consumer
 * list ordered by store amounts has published those amounts without printing a single digit —
 * so these tests assert *order*, not just the rendered price, on both surfaces.
 *
 * The fixture is built so the two levels disagree in both directions:
 *
 *   product   consumer    store
 *   الف       300,000     150,000   ← cheapest for a store, dearest for a consumer
 *   ب         100,000     900,000   ← cheapest for a consumer, dearest for a store
 *   ج         200,000     200,000   ← the control
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier('09121230101');
    $this->category = catalogCategory('price-ordering', null, 'مرتب‌سازی قیمت');

    $this->alpha = catalogProduct($this->supplier, ['name' => 'کالای الف'], [
        'consumer' => ['amount' => 300_000],
        'store' => ['amount' => 150_000],
    ], 5, $this->category);

    $this->beta = catalogProduct($this->supplier, ['name' => 'کالای ب'], [
        'consumer' => ['amount' => 100_000],
        'store' => ['amount' => 900_000],
    ], 5, $this->category);

    $this->gamma = catalogProduct($this->supplier, ['name' => 'کالای ج'], [
        'consumer' => ['amount' => 200_000],
        'store' => ['amount' => 200_000],
    ], 5, $this->category);
});

/** @param  array<int, string>  $roles */
function priceStoreUser(): User
{
    return catalogConsumer([RoleCode::Store], '09121230102', 'فروشگاه مرتب‌سازی');
}

it('orders the HTML listing by the consumer level for a guest', function (): void {
    $this->get('/catalog?sort=price_asc')
        ->assertOk()
        ->assertSeeInOrder(['کالای ب', 'کالای ج', 'کالای الف'])
        ->assertDontSee('150,000')
        ->assertDontSee('900,000');
});

it('orders the same URL by the store level for a store session, and shows only that level', function (): void {
    $this->actingAs(priceStoreUser())
        ->withSession(['active_role_code' => RoleCode::Store->value])
        ->get('/catalog?sort=price_asc')
        ->assertOk()
        ->assertSeeInOrder(['کالای الف', 'کالای ج', 'کالای ب'])
        ->assertDontSee('100,000')
        ->assertDontSee('300,000');
});

it('orders the JSON listing by the consumer level and carries no store amount at all', function (): void {
    $response = $this->getJson('/api/v1/catalog/products?sort=price_asc')->assertOk();

    expect(array_column($response->json('data'), 'name'))
        ->toBe(['کالای ب', 'کالای ج', 'کالای الف'])
        ->and($response->json('price_level'))->toBe('consumer')
        ->and($response->getContent())->not->toContain('150000')
        ->and($response->getContent())->not->toContain('900000');
});

it('orders the JSON listing by the level a token opts into, and only that level', function (): void {
    Sanctum::actingAs(priceStoreUser(), ['identity:read']);

    $response = $this->withHeader('X-Active-Role', 'store')
        ->getJson('/api/v1/catalog/products?sort=price_asc')
        ->assertOk();

    expect(array_column($response->json('data'), 'name'))
        ->toBe(['کالای الف', 'کالای ج', 'کالای ب'])
        ->and($response->json('price_level'))->toBe('store')
        ->and($response->getContent())->not->toContain('100000')
        ->and($response->getContent())->not->toContain('300000');
});

it('ignores X-Active-Role for a role the caller does not hold', function (): void {
    Sanctum::actingAs(catalogConsumer([RoleCode::Consumer], '09121230103', 'مصرف‌کننده'), ['identity:read']);

    $this->withHeader('X-Active-Role', 'store')
        ->getJson('/api/v1/catalog/products?sort=price_asc')
        ->assertOk()
        ->assertJsonPath('price_level', 'consumer');
});

it('applies the price range to the consumer level, so a store-only amount cannot include a product', function (): void {
    // Consumer levels: ب 100,000 · ج 200,000 · الف 300,000 → only ب and ج are under 250,000.
    $guest = $this->getJson('/api/v1/catalog/products?price_max=250000')->assertOk();

    expect(array_column($guest->json('data'), 'name'))->toEqualCanonicalizing(['کالای ب', 'کالای ج'])
        ->and($guest->getContent())->not->toContain('900000');

    // Store levels: الف 150,000 · ج 200,000 · ب 900,000 → ب falls out, الف falls in.
    Sanctum::actingAs(priceStoreUser(), ['identity:read']);

    $store = $this->withHeader('X-Active-Role', 'store')
        ->getJson('/api/v1/catalog/products?price_max=250000')
        ->assertOk();

    expect(array_column($store->json('data'), 'name'))->toEqualCanonicalizing(['کالای الف', 'کالای ج'])
        ->and($store->getContent())->not->toContain('900000');
});

it('applies a price floor on the viewer level only', function (): void {
    // Consumer floor 250,000 → الف alone (300,000). A store floor would have excluded it.
    $guest = $this->getJson('/api/v1/catalog/products?price_min=250000')->assertOk();

    expect(array_column($guest->json('data'), 'name'))->toBe(['کالای الف'])
        ->and($guest->getContent())->not->toContain('150000');
});
