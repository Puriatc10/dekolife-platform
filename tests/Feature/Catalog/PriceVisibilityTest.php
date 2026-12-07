<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/*
 * ADR-0011, the security half: a consumer must never receive a partner price — not hidden by a
 * template, but never selected. These tests exercise both surfaces (HTML and JSON), the
 * active-role rule for a dual-role account, the API's opt-in header, and the fallback that
 * keeps a missing level from becoming a zero.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier();
    $this->category = catalogCategory('wall-finish', null, 'پوشش دیوار');
    $this->product = catalogProduct(
        $this->supplier,
        ['name' => 'کاغذ دیواری مدل الف'],
        ['consumer' => ['amount' => 1_000_000], 'store' => ['amount' => 800_000]],
        7,
        $this->category,
    );
});

it('shows a guest only the consumer price in HTML', function (): void {
    $this->get('/products/'.$this->product->slug)
        ->assertOk()
        ->assertSee('1,000,000')
        ->assertDontSee('800,000');
});

it('shows a dual-role account the price of its active role only', function (): void {
    /** @var User $dual */
    $dual = catalogConsumer([RoleCode::Consumer, RoleCode::Store], '09121230010', 'فروشگاه و مصرف‌کننده');

    // Active role = consumer, even though the account also holds the store role.
    $this->actingAs($dual)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->get('/products/'.$this->product->slug)
        ->assertOk()
        ->assertSee('1,000,000')
        ->assertDontSee('800,000');

    // Active role = store: now the partner price is the one shown, and the consumer amount is
    // not part of the response.
    $this->actingAs($dual)
        ->withSession(['active_role_code' => RoleCode::Store->value])
        ->get('/products/'.$this->product->slug)
        ->assertOk()
        ->assertSee('800,000')
        ->assertDontSee('1,000,000');
});

it('never puts a partner amount in the JSON API for a guest or a consumer token', function (): void {
    $guest = $this->getJson('/api/v1/catalog/products/'.$this->product->slug)->assertOk();

    expect($guest->json('data.price.amount'))->toBe(1_000_000)
        ->and($guest->json('data.price.level'))->toBe('consumer')
        ->and($guest->getContent())->not->toContain('800000');

    /** @var User $consumer */
    $consumer = catalogConsumer([RoleCode::Consumer], '09121230011', 'مصرف‌کننده');
    Sanctum::actingAs($consumer, ['identity:read']);

    $authed = $this->getJson('/api/v1/catalog/products/'.$this->product->slug)->assertOk();

    expect($authed->json('data.price.amount'))->toBe(1_000_000)
        ->and($authed->getContent())->not->toContain('800000');
});

it('gives a store token its own price only when it opts in with X-Active-Role', function (): void {
    /** @var User $store */
    $store = catalogConsumer([RoleCode::Store], '09121230012', 'فروشگاه');
    Sanctum::actingAs($store, ['identity:read']);

    // Safe default: consumer price even for a store token.
    $default = $this->getJson('/api/v1/catalog/products/'.$this->product->slug)->assertOk();
    expect($default->json('data.price.amount'))->toBe(1_000_000)
        ->and($default->json('data.price.level'))->toBe('consumer');

    // Explicit opt-in to the level the token's user actually holds.
    $optedIn = $this->withHeader('X-Active-Role', 'store')
        ->getJson('/api/v1/catalog/products/'.$this->product->slug)
        ->assertOk();

    expect($optedIn->json('data.price.amount'))->toBe(800_000)
        ->and($optedIn->json('data.price.level'))->toBe('store')
        ->and($optedIn->json('data.price.fallback'))->toBeFalse()
        ->and($optedIn->getContent())->not->toContain('1000000');
});

it('ignores an X-Active-Role for a level the caller does not hold', function (): void {
    /** @var User $consumer */
    $consumer = catalogConsumer([RoleCode::Consumer], '09121230013', 'مصرف‌کننده');
    Sanctum::actingAs($consumer, ['identity:read']);

    $response = $this->withHeader('X-Active-Role', 'store')
        ->getJson('/api/v1/catalog/products/'.$this->product->slug)
        ->assertOk();

    expect($response->json('data.price.amount'))->toBe(1_000_000)
        ->and($response->json('data.price.level'))->toBe('consumer');
});

it('falls back to the default level and flags it instead of showing a zero', function (): void {
    $product = catalogProduct(
        $this->supplier,
        ['name' => 'کالای بدون قیمت فروشگاه'],
        ['consumer' => ['amount' => 450_000]],
        1,
        $this->category,
    );

    /** @var User $store */
    $store = catalogConsumer([RoleCode::Store], '09121230014', 'فروشگاه دوم');
    Sanctum::actingAs($store, ['identity:read']);

    $response = $this->withHeader('X-Active-Role', 'store')
        ->getJson('/api/v1/catalog/products/'.$product->slug)
        ->assertOk();

    expect($response->json('data.price.amount'))->toBe(450_000)
        ->and($response->json('data.price.fallback'))->toBeTrue()
        ->and($response->json('data.price.level'))->toBe('store');
});

it('applies the same integer rounding to the discount as to the displayed price', function (): void {
    $product = catalogProduct(
        $this->supplier,
        ['name' => 'کالای تخفیف‌دار'],
        ['consumer' => ['amount' => 999, 'discount_percent' => 10]],
        1,
        $this->category,
    );

    $response = $this->getJson('/api/v1/catalog/products/'.$product->slug)->assertOk();

    // 999 − round(999 × 10%) = 999 − 100 = 899 (half-up, one rounding in Money::percentage).
    expect($response->json('data.price.final_amount'))->toBe(899)
        ->and($response->json('data.price.discount_percent'))->toBe(10);
});

it('keeps an archived product out of the storefront and the API', function (): void {
    $product = catalogProduct($this->supplier, ['status' => Product::STATUS_ARCHIVED], category: $this->category);

    $this->get('/products/'.$product->slug)->assertNotFound();
    $this->getJson('/api/v1/catalog/products/'.$product->slug)->assertNotFound();
});
