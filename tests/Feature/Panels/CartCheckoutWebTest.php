<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier('09121770001', 'تأمین‌کنندهٔ وب');
    $this->buyer = catalogConsumer([RoleCode::Consumer, RoleCode::Store], '09121770002', 'فروشگاه وب');
    $this->buyer->forceFill(['must_change_password' => false])->save();
    $this->marketer = catalogConsumer([RoleCode::Marketer], '09121770003', 'بازاریاب وب');
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketer->getKey()])->save();
    $this->other = catalogConsumer([RoleCode::Consumer], '09121770004', 'خریدار دیگر');

    $this->product = commerceProduct($this->supplier, stock: 10, prices: [
        'consumer' => ['amount' => 1_000_000],
        'store' => ['amount' => 850_000],
    ]);

    app(PointsLedger::class)->award($this->buyer, 120, 'seed', 'seed:points:buyer');
});

/** @param array<string, mixed> $session */
function cartWebGet(User $user, string $uri, array $session = []): TestResponse
{
    return test()->actingAs($user)->withSession($session)->get($uri);
}

it('shows the store price, applies the seeded 5 percent tier, checks out and pays through the fake gateway', function (): void {
    $store = ['active_role_code' => 'store'];

    cartWebGet($this->buyer, '/products/'.$this->product->slug, $store)
        ->assertOk()
        ->assertSee('850,000')
        ->assertDontSee('1,000,000');

    cartWebGet($this->other, '/products/'.$this->product->slug)
        ->assertOk()
        ->assertSee('1,000,000')
        ->assertDontSee('850,000');

    $this->actingAs($this->buyer)->withSession($store)
        ->post('/cart/items', ['product_id' => $this->product->getKey(), 'quantity' => 2])
        ->assertRedirect(route('cart.show'));

    $cart = cartWebGet($this->buyer, '/cart', $store)
        ->assertOk()
        ->assertSee('1,700,000')
        ->assertSee('85,000')
        ->assertSee('1,615,000');

    preg_match('/name="quote_hash" value="([a-f0-9]{64})"/', $cart->getContent(), $quoteMatch);
    preg_match('/name="idempotency_key" value="([A-Z0-9]+)"/', $cart->getContent(), $keyMatch);

    expect($quoteMatch[1] ?? null)->not->toBeNull()
        ->and($keyMatch[1] ?? null)->not->toBeNull();

    $checkout = $this->actingAs($this->buyer)->withSession($store)->post('/checkout', array_merge([
        'quote_hash' => $quoteMatch[1],
        'idempotency_key' => $keyMatch[1],
    ], commerceDeliveryAddress()));

    $order = Order::query()->firstOrFail();
    $checkout->assertRedirect(route('store.orders.show', $order));

    expect($order->status)->toBe(Order::STATUS_AWAITING_PAYMENT)
        ->and((int) $order->grand_total_amount)->toBe(1_615_000)
        ->and((int) $order->loyalty_discount_amount)->toBe(85_000);

    cartWebGet($this->buyer, '/store/orders/'.$order->getKey(), $store)
        ->assertOk()
        ->assertSee('پرداخت سفارش');

    $pay = $this->actingAs($this->buyer)->withSession($store)
        ->post('/orders/'.$order->getKey().'/pay');

    $location = (string) $pay->headers->get('Location');
    $pay->assertRedirect();
    expect($location)->toContain('/payments/fake/');

    cartWebGet($this->buyer, $location, $store)
        ->assertOk()
        ->assertSee('درگاه پرداخت آزمایشی')
        ->assertSee('1,615,000');

    cartWebGet($this->other, $location)
        ->assertNotFound();

    $this->actingAs($this->buyer)->withSession($store)
        ->post($location.'/pay')
        ->assertRedirect(route('store.orders.show', $order));

    $order->refresh();
    $payment = Payment::query()->firstOrFail();

    expect($payment->status)->toBe(Payment::STATUS_CAPTURED)
        ->and($payment->application_status)->toBe(Payment::APPLICATION_APPLIED)
        ->and($order->subOrders()->firstOrFail()->status)->toBe(SubOrder::STATUS_PAID)
        ->and(app(PointsLedger::class)->balanceFor($this->buyer))->toBe(120 + 161)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(80_750);

    cartWebGet($this->buyer, '/store/orders/'.$order->getKey(), $store)
        ->assertOk()
        ->assertSee('پرداخت‌شده')
        ->assertSee('281');
});

it('keeps the buyer panels role-scoped and refuses the fake gateway when it is not active', function (): void {
    cartWebGet($this->buyer, '/account/orders', ['active_role_code' => 'store'])->assertForbidden();
    cartWebGet($this->buyer, '/store/orders', ['active_role_code' => 'consumer'])->assertForbidden();

    cartWebGet($this->supplier, '/cart', ['active_role_code' => 'supplier'])->assertForbidden();

    $pay = $this->actingAs($this->buyer)->withSession(['active_role_code' => 'consumer'])
        ->post('/cart/items', ['product_id' => $this->product->getKey(), 'quantity' => 1]);
    $pay->assertRedirect(route('cart.show'));

    $cart = cartWebGet($this->buyer, '/cart', ['active_role_code' => 'consumer']);
    preg_match('/name="quote_hash" value="([a-f0-9]{64})"/', $cart->getContent(), $quoteMatch);
    preg_match('/name="idempotency_key" value="([A-Z0-9]+)"/', $cart->getContent(), $keyMatch);

    $this->actingAs($this->buyer)->withSession(['active_role_code' => 'consumer'])->post('/checkout', array_merge([
        'quote_hash' => $quoteMatch[1],
        'idempotency_key' => $keyMatch[1],
    ], commerceDeliveryAddress()));

    $order = Order::query()->firstOrFail();

    $start = $this->actingAs($this->buyer)->withSession(['active_role_code' => 'consumer'])
        ->post('/orders/'.$order->getKey().'/pay');

    $location = (string) $start->headers->get('Location');

    cartWebGet($this->buyer, $location, ['active_role_code' => 'consumer'])->assertOk();

    config(['payments.gateway' => 'zarinpal']);

    cartWebGet($this->buyer, $location, ['active_role_code' => 'consumer'])->assertNotFound();
});
