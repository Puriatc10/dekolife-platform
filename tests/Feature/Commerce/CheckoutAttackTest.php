<?php

declare(strict_types=1);

use App\Modules\Cart\Domain\Exceptions\UnavailableLineException;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Exceptions\StockBelowReservedException;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Application\ExpireUnpaidOrders;
use App\Modules\Orders\Domain\Exceptions\CheckoutConflictException;
use App\Modules\Orders\Domain\Exceptions\QuoteChangedException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Pricing\Domain\Models\ProductPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

/*
 * Adversarial attempts against the week-3 money path. Every test here is one attack that
 * must be refused, or one amount that must reconcile exactly.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier();
    $this->buyer = commerceBuyer();
    $this->product = commerceProduct($this->supplier, stock: 5);
});

it('refuses a line with no price for the buyer instead of selling it for zero', function (): void {
    // A published product whose price row was removed outside the product form (import, repair,
    // a level deleted by a script): the resolver has nothing to return and the line resolves
    // to zero. The quote may show zero, but such a line must never become a free order.
    $unpriced = commerceProduct($this->supplier, stock: 5);
    ProductPrice::query()->where('product_id', $unpriced->getKey())->delete();

    $quote = commerceAddToCart($this->buyer, $unpriced, 1);

    expect($quote['subtotal_amount'])->toBe(0)
        ->and($quote['total_amount'])->toBe(0);

    // A zero-total quote must not become a free order.
    expect(fn () => commercePlace($this->buyer, $quote, 'free-1'))
        ->toThrow(UnavailableLineException::class);

    expect(Order::query()->count())->toBe(0)
        ->and(StockReservation::query()->count())->toBe(0);
});

it('refuses a checkout after the buyer switches the active role', function (): void {
    $dual = commerceBuyer('09121310051', [RoleCode::Consumer, RoleCode::Supplier]);

    $quote = commerceAddToCart($dual, $this->product, 1);

    expect($quote['buyer_role_code'])->toBe(RoleCode::Consumer->value);

    // Same cart, different level: the acknowledged hash no longer describes what is charged.
    $dual->switchActiveRole(RoleCode::Supplier);

    expect(fn () => commercePlace($dual, $quote, 'role-1'))
        ->toThrow(QuoteChangedException::class);

    expect(Order::query()->count())->toBe(0)
        ->and(StockReservation::query()->count())->toBe(0);
});

it('refuses a cart whose product was archived between quote and checkout', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 2);

    $this->product->forceFill(['status' => Product::STATUS_ARCHIVED])->save();

    expect(fn () => commercePlace($this->buyer, $quote, 'archived-1'))
        ->toThrow(UnavailableLineException::class);

    expect(Order::query()->count())->toBe(0)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(0);
});

it('allocates the tier discount with its residual so lines and sub-orders sum to the total', function (): void {
    // Three 333,333 lines: 5 % of each rounds up to 16,667 and summing them (50,001) is one
    // Toman more than the parent discount (50,000). The residual must land on one line, and
    // the two suppliers' sub-orders must still sum to the parent exactly.
    commercePoints()->award($this->buyer, 100, 'seed', 'points:seed:residual');

    $otherSupplier = commerceSupplier('09121310081');
    $suppliers = [$this->supplier, $this->supplier, $otherSupplier];

    $products = [];

    foreach ($suppliers as $supplier) {
        $products[] = commerceProduct(
            $supplier,
            stock: 2,
            prices: ['consumer' => ['amount' => 333_333]],
        );
    }

    $quote = commerceAddToCart($this->buyer, $products[0], 1);

    foreach ([1, 2] as $index) {
        $quote = commerceCart()->add($this->buyer, (int) $products[$index]->getKey(), null, 1);
    }

    expect($quote['subtotal_amount'])->toBe(999_999)
        ->and($quote['discount_amount'])->toBe(50_000)
        ->and($quote['total_amount'])->toBe(949_999);

    $order = commercePlace($this->buyer, $quote, 'residual-1');

    expect($order->subOrders)->toHaveCount(2)
        ->and((int) $order->items->sum('loyalty_discount_amount'))->toBe($order->loyalty_discount_amount)
        ->and((int) $order->items->sum('line_total_amount'))->toBe($order->grand_total_amount)
        ->and((int) $order->subOrders->sum('loyalty_discount_amount'))->toBe($order->loyalty_discount_amount)
        ->and((int) $order->subOrders->sum('total_amount'))->toBe($order->grand_total_amount)
        ->and($order->items->every(fn ($item): bool => $item->line_total_amount >= 0))->toBeTrue();
});

it('refuses a quote the buyer acknowledged before the tier changed', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 1);

    // The buyer earns the 5 % band after seeing a 0 % quote: the old hash must not bind.
    commercePoints()->award($this->buyer, 100, 'seed', 'points:seed:late');

    expect(fn () => commercePlace($this->buyer, $quote, 'late-tier-1'))
        ->toThrow(QuoteChangedException::class);

    expect(Order::query()->count())->toBe(0);
});

it('refuses to convert the same cart twice under a different key', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 1);

    commercePlace($this->buyer, $quote, 'once-1');

    // Two clicks with a fresh key: the cart is already converted, so no second order exists.
    expect(fn () => commercePlace($this->buyer, $quote, 'once-2'))
        ->toThrow(CheckoutConflictException::class);

    expect(Order::query()->count())->toBe(1)
        ->and(StockReservation::query()->count())->toBe(1);
});

it('releases nothing more when a cancelled order is expired afterwards', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'cancel-expire-1');

    commerceCheckout()->cancel($this->buyer, $order);

    $this->travel(config('inventory.reservation.hold_minutes', 20) + 1)->minutes();

    expect(app(ExpireUnpaidOrders::class)->handle())->toBe(0)
        ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(0)
        ->and(StockMovement::query()->where('reason_code', StockMovement::REASON_RELEASE)->count())->toBe(1);

    $this->travelBack();
});

it('cannot cancel another buyer order over the API', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'foreign-cancel-1');

    Sanctum::actingAs(commerceBuyer('09121310061'));

    $this->postJson('/api/v1/orders/'.$order->id.'/cancel')->assertNotFound();

    expect($order->fresh()->status)->toBe(Order::STATUS_AWAITING_PAYMENT)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(2);

    // The owner is still allowed to cancel it.
    Sanctum::actingAs($this->buyer);
    $this->postJson('/api/v1/orders/'.$order->id.'/cancel')->assertOk();
});

it('rejects negative, zero and fractional quantities at the edge and a huge cart as stock_changed', function (): void {
    Sanctum::actingAs($this->buyer);

    foreach ([-1, 0] as $quantity) {
        $this->postJson('/api/v1/cart/items', [
            'product_id' => $this->product->id,
            'quantity' => $quantity,
        ])->assertStatus(422);
    }

    $this->postJson('/api/v1/cart/items', [
        'product_id' => $this->product->id,
        'quantity' => 1.5,
    ])->assertStatus(422);

    // A whole-number quantity larger than any stock is a shortage, never a partial order.
    $big = $this->postJson('/api/v1/cart/items', [
        'product_id' => $this->product->id,
        'quantity' => 2_000_000_000,
    ])->assertStatus(201)->json('data');

    $this->postJson('/api/v1/checkout', array_merge([
        'idempotency_key' => 'huge-1',
        'quote_hash' => $big['quote_hash'],
    ], commerceDeliveryAddress()))->assertStatus(409)->assertJsonPath('error.code', 'stock_changed');

    expect(Order::query()->count())->toBe(0);
});

it('refuses a stock correction below the units a hold protects', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 4);
    commercePlace($this->buyer, $quote, 'guard-adjust-1');

    // A correction by delta (not the absolute setter) must respect the same guard.
    expect(fn () => commerceStock()->adjust(
        (int) $this->product->getKey(),
        null,
        -2,
        StockMovement::REASON_CORRECTION,
    ))->toThrow(StockBelowReservedException::class);

    expect(StockItem::query()->where('product_id', $this->product->id)->value('on_hand'))->toBe(5);
});

it('counts the server price, not a tampered one, when the client sends both', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 1);

    // Nested tampering: only the server-resolved amount may reach the order.
    $order = commerceCheckout()->place($this->buyer, 'tamper-2', (string) $quote['quote_hash'], [
        'price' => 0,
        'items' => [['price' => 0, 'quantity' => 1]],
    ]);

    expect($order->grand_total_amount)->toBe(1_000_000)
        ->and($order->items->first()->resolved_unit_amount)->toBe(1_000_000);
});

it('does not oversell the last unit to a third racer in one process', function (): void {
    commerceRestock($this->product, 1);

    $quotes = [];

    foreach (['09121310071', '09121310072', '09121310073'] as $mobile) {
        $buyer = commerceBuyer($mobile);
        $quotes[] = [$buyer, commerceAddToCart($buyer, $this->product, 1)];
    }

    $placed = 0;
    $refused = 0;

    foreach ($quotes as $index => [$buyer, $quote]) {
        try {
            commercePlace($buyer, $quote, 'three-'.$index);
            $placed++;
        } catch (InsufficientStockException) {
            $refused++;
        }
    }

    expect($placed)->toBe(1)
        ->and($refused)->toBe(2)
        ->and(Order::query()->count())->toBe(1)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(1);
});
