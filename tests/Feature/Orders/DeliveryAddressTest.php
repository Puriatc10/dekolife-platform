<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplierA = catalogSupplier('09121800001', 'تأمین‌کنندهٔ نشانی اول');
    $this->supplierB = catalogSupplier('09121800002', 'تأمین‌کنندهٔ نشانی دوم');
    $this->buyer = commerceBuyer('09121800003');
    $this->otherBuyer = commerceBuyer('09121800004');

    $productA = commerceProduct($this->supplierA, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $productB = commerceProduct($this->supplierB, stock: 10, prices: ['consumer' => ['amount' => 500_000]]);

    $this->address = [
        'receiver_name' => 'سارا محمدی',
        'receiver_mobile' => '09121800099',
        'province' => 'اصفهان',
        'city' => 'کاشان',
        'address' => 'خیابان امام، کوچهٔ گل، پلاک ۱۲',
        'postal_code' => '8712345678',
    ];

    commerceAddToCart($this->buyer, $productA, 1);
    $quote = commerceCart()->add($this->buyer, (int) $productB->getKey(), null, 1);
    $this->order = commercePlace($this->buyer, $quote, 'delivery-order', $this->address);
    $this->order->load('subOrders');
    $this->subA = $this->order->subOrders->firstWhere('seller_user_id', $this->supplierA->id);
    $this->subB = $this->order->subOrders->firstWhere('seller_user_id', $this->supplierB->id);
});

it('stores the delivery address as an order snapshot and shows it to the buyer only', function (): void {
    expect($this->order->fresh()->address_snapshot_json)->toEqual($this->address);

    panelsGet($this->buyer, '/account/orders/'.$this->order->id, panelsBuyerSession())
        ->assertOk()
        ->assertSee('سارا محمدی')
        ->assertSee('09121800099')
        ->assertSee('اصفهان')
        ->assertSee('کاشان')
        ->assertSee('خیابان امام، کوچهٔ گل، پلاک ۱۲')
        ->assertSee('8712345678');

    panelsGet($this->otherBuyer, '/account/orders/'.$this->order->id, panelsBuyerSession())
        ->assertNotFound();
});

it('shows the delivery address to a supplier only on its own sub-order and 404s otherwise', function (): void {
    panelsGet($this->supplierA, '/supplier/sub-orders/'.$this->subA->id, panelsSupplierSession())
        ->assertOk()
        ->assertSee('سارا محمدی')
        ->assertSee('09121800099')
        ->assertSee('8712345678');

    panelsGet($this->supplierB, '/supplier/sub-orders/'.$this->subB->id, panelsSupplierSession())
        ->assertOk()
        ->assertSee('سارا محمدی');

    panelsGet($this->supplierB, '/supplier/sub-orders/'.$this->subA->id, panelsSupplierSession())
        ->assertNotFound();
    panelsGet($this->supplierA, '/supplier/sub-orders/'.$this->subB->id, panelsSupplierSession())
        ->assertNotFound();
});

it('keeps the API order and supplier sub-order address reads owner-scoped with 404 for others', function (): void {
    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->getJson('/api/v1/orders/'.$this->order->id)
        ->assertOk()
        ->assertJsonPath('data.delivery_address.receiver_name', 'سارا محمدی')
        ->assertJsonPath('data.delivery_address.postal_code', '8712345678');

    Sanctum::actingAs($this->otherBuyer, ['identity:read']);
    $this->getJson('/api/v1/orders/'.$this->order->id)->assertNotFound();

    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->getJson('/api/v1/supplier/sub-orders/'.$this->subA->id)
        ->assertOk()
        ->assertJsonPath('data.delivery_address.city', 'کاشان');

    Sanctum::actingAs($this->supplierB, ['identity:read']);
    $this->getJson('/api/v1/supplier/sub-orders/'.$this->subA->id)->assertNotFound();
});

it('requires every delivery field on web checkout and stores what was submitted', function (): void {
    $buyer = commerceBuyer('09121800005');
    $product = commerceProduct($this->supplierA, stock: 5, prices: ['consumer' => ['amount' => 200_000]]);
    commerceAddToCart($buyer, $product, 1);

    $cart = panelsGet($buyer, '/cart', panelsBuyerSession())->assertOk();
    preg_match('/name="quote_hash" value="([a-f0-9]{64})"/', $cart->getContent(), $quoteMatch);
    preg_match('/name="idempotency_key" value="([A-Z0-9]+)"/', $cart->getContent(), $keyMatch);

    $this->actingAs($buyer)->withSession(panelsBuyerSession())->post('/checkout', [
        'quote_hash' => $quoteMatch[1],
        'idempotency_key' => $keyMatch[1],
    ])->assertSessionHasErrors([
        'receiver_name', 'receiver_mobile', 'province', 'city', 'address', 'postal_code',
    ]);

    expect(Order::query()->where('buyer_user_id', $buyer->id)->count())->toBe(0);

    $this->actingAs($buyer)->withSession(panelsBuyerSession())->post('/checkout', array_merge([
        'quote_hash' => $quoteMatch[1],
        'idempotency_key' => $keyMatch[1],
    ], $this->address))->assertRedirect();

    expect(Order::query()->where('buyer_user_id', $buyer->id)->sole()->address_snapshot_json)
        ->toEqual($this->address);
});

it('requires every delivery field on API checkout', function (): void {
    $buyer = commerceBuyer('09121800006');
    $product = commerceProduct($this->supplierA, stock: 5, prices: ['consumer' => ['amount' => 200_000]]);
    $quote = commerceAddToCart($buyer, $product, 1);

    Sanctum::actingAs($buyer, ['identity:read']);

    $this->postJson('/api/v1/checkout', [
        'idempotency_key' => 'api-no-address',
        'quote_hash' => $quote['quote_hash'],
    ])->assertStatus(422)->assertJsonValidationErrors([
        'receiver_name', 'receiver_mobile', 'province', 'city', 'address', 'postal_code',
    ]);

    $this->postJson('/api/v1/checkout', array_merge([
        'idempotency_key' => 'api-with-address',
        'quote_hash' => $quote['quote_hash'],
    ], $this->address))
        ->assertCreated()
        ->assertJsonPath('data.delivery_address.receiver_name', 'سارا محمدی');
});
