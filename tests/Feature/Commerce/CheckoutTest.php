<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Exceptions\StockBelowReservedException;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Application\ExpireUnpaidOrders;
use App\Modules\Orders\Domain\Exceptions\QuoteChangedException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderItem;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Pricing\Domain\Models\ProductPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/*
 * Week 3 of the MVP scope: server-priced cart, all-or-nothing checkout split per supplier,
 * atomic stock reservation with expiry, and the 4 %/5 % tier applied exactly once.
 *
 * Each test is one falsifiable rule of ADR-0013 / DEC-101…104 / DEC-108.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier();
    $this->buyer = commerceBuyer();
    $this->product = commerceProduct($this->supplier, stock: 5);
});

it('prices the cart on the server and ignores any client amount', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 2);

    // The only amount in the response is the one the server resolved.
    expect($quote['subtotal_amount'])->toBe(2_000_000)
        ->and($quote['total_amount'])->toBe(2_000_000)
        ->and($quote['lines'][0]['resolved_unit_amount'])->toBe(1_000_000);

    // A tampered payload changes nothing: the order is created at the server's own numbers.
    $order = commerceCheckout()->place(
        $this->buyer,
        'tamper-1',
        (string) $quote['quote_hash'],
        ['unit_price' => 1, 'total_amount' => 1, 'discount_amount' => 999_999],
    );

    expect($order->items_subtotal_amount)->toBe(2_000_000)
        ->and($order->grand_total_amount)->toBe(2_000_000)
        ->and($order->items->first()->resolved_unit_amount)->toBe(1_000_000);

    // …and the attempt is on the audit trail as tampering, not as a silently dropped field.
    $audit = DB::table('adm_audit_logs')
        ->where('event', 'orders.checkout.client_amount_ignored')
        ->orderByDesc('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and(json_decode((string) $audit->changes, true)['fields'])
        ->toContain('unit_price', 'total_amount', 'discount_amount');
});

it('creates one order split per supplier with an item price snapshot', function (): void {
    $otherSupplier = commerceSupplier('09121310011');
    $otherProduct = commerceProduct($otherSupplier, stock: 3, prices: ['consumer' => ['amount' => 500_000]]);

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $quote = commerceCart()->add($this->buyer, (int) $otherProduct->getKey(), null, 1);

    $order = commercePlace($this->buyer, $quote, 'split-1');

    expect($order->subOrders)->toHaveCount(2)
        ->and($order->items)->toHaveCount(2)
        ->and($order->grand_total_amount)->toBe(2_500_000);

    // Two sellers, two children, and the children sum to the parent exactly.
    expect((int) $order->subOrders->sum('total_amount'))->toBe($order->grand_total_amount)
        ->and($order->subOrders->pluck('seller_user_id')->sort()->values()->all())
        ->toBe(collect([$this->supplier->id, $otherSupplier->id])->sort()->values()->all());

    $item = $order->items->firstWhere('product_id', $this->product->id);

    expect($item->resolved_unit_amount)->toBe(1_000_000)
        ->and($item->product_title_snapshot)->toBe($this->product->name)
        ->and($item->sku_snapshot)->toBe($this->product->sku)
        ->and($item->price_snapshot_json['resolved_unit_amount'])->toBe(1_000_000);

    // A later catalogue edit must not touch the order: it reads snapshots, not Pricing.
    $this->product->forceFill(['name' => 'نام تازه'])->save();
    ProductPrice::query()
        ->where('product_id', $this->product->id)
        ->update(['amount' => 9_999_999]);

    expect(OrderItem::query()->whereKey($item->id)->first()->resolved_unit_amount)->toBe(1_000_000)
        ->and(OrderItem::query()->whereKey($item->id)->first()->product_title_snapshot)->toBe('کالای هفتهٔ سوم');
});

it('reserves stock atomically and refuses the buyer who lost the last unit', function (): void {
    commerceRestock($this->product, 1);

    $rival = commerceBuyer('09121310021');

    $firstQuote = commerceAddToCart($this->buyer, $this->product, 1);
    $secondQuote = commerceAddToCart($rival, $this->product, 1);

    $order = commercePlace($this->buyer, $firstQuote, 'race-1');

    expect($order->status)->toBe(Order::STATUS_AWAITING_PAYMENT)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(1);

    // The loser is refused with the shortage; nothing of theirs is created.
    expect(fn () => commercePlace($rival, $secondQuote, 'race-2'))
        ->toThrow(InsufficientStockException::class);

    expect(Order::query()->where('buyer_user_id', $rival->id)->count())->toBe(0)
        ->and(SubOrder::query()->where('seller_user_id', $this->supplier->id)->count())->toBe(1)
        ->and(StockReservation::query()->count())->toBe(1);
});

it('rejects a checkout whose quote changed', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 1);

    // The supplier raises the price after the buyer saw the quote.
    ProductPrice::query()
        ->where('product_id', $this->product->id)
        ->update(['amount' => 1_500_000]);

    expect(fn () => commercePlace($this->buyer, $quote, 'changed-1'))
        ->toThrow(QuoteChangedException::class);

    // No order and no hold were created by the refused attempt.
    expect(Order::query()->count())->toBe(0)
        ->and(StockReservation::query()->count())->toBe(0)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(0);

    // Acknowledging the new quote succeeds at the new price.
    $newQuote = commerceCart()->quoteFor($this->buyer);
    $order = commercePlace($this->buyer, $newQuote, 'changed-2');

    expect($order->grand_total_amount)->toBe(1_500_000);
});

it('applies the 4% tier discount exactly once', function (): void {
    commercePoints()->award($this->buyer, 50, 'seed', 'points:seed:4pct');

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'tier-4');

    // 2,000,000 − 4 % (80,000) = 1,920,000. The discount is not per sub-order and not re-applied.
    expect($order->loyalty_discount_amount)->toBe(80_000)
        ->and($order->grand_total_amount)->toBe(1_920_000)
        ->and((int) $order->items->sum('loyalty_discount_amount'))->toBe(80_000)
        ->and((int) $order->subOrders->sum('loyalty_discount_amount'))->toBe(80_000)
        ->and((int) $order->subOrders->sum('total_amount'))->toBe(1_920_000);
});

it('applies the 5% tier at the inclusive lower bound and none at zero points', function (): void {
    commercePoints()->award($this->buyer, 100, 'seed', 'points:seed:5pct');

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'tier-5');

    expect($order->loyalty_discount_amount)->toBe(100_000)
        ->and($order->grand_total_amount)->toBe(1_900_000);

    // A buyer with no points gets no discount — the band table starts at 1.
    $fresh = commerceBuyer('09121310031');
    $freshQuote = commerceAddToCart($fresh, $this->product, 1);
    $freshOrder = commercePlace($fresh, $freshQuote, 'tier-0');

    expect($freshOrder->loyalty_discount_amount)->toBe(0)
        ->and($freshOrder->grand_total_amount)->toBe(1_000_000);
});

it('releases the stock of an expired reservation', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 3);
    $order = commercePlace($this->buyer, $quote, 'expire-1');

    expect(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(3);

    $this->travel(config('inventory.reservation.hold_minutes', 20) + 1)->minutes();

    expect(app(ExpireUnpaidOrders::class)->handle())->toBe(1);

    expect($order->fresh()->status)->toBe(Order::STATUS_EXPIRED)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(0)
        ->and(StockReservation::query()->where('order_id', $order->id)->where('status', 'held')->count())->toBe(0);

    // A second pass is a no-op: expiry is idempotent, it never releases twice.
    expect(app(ExpireUnpaidOrders::class)->handle())->toBe(0)
        ->and(StockMovement::query()->where('reason_code', 'release')->count())->toBe(1);

    $this->travelBack();
});

it('releases the stock when the buyer cancels an unpaid order', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'cancel-1');

    commerceCheckout()->cancel($this->buyer, $order);

    expect($order->fresh()->status)->toBe(Order::STATUS_CANCELLED)
        ->and(StockItem::query()->where('product_id', $this->product->id)->value('reserved'))->toBe(0)
        ->and(StockReservation::query()->where('order_id', $order->id)->where('status', 'released')->count())->toBe(1);
});

it('refuses a stock correction below the held units', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 4);
    commercePlace($this->buyer, $quote, 'guard-1');

    expect(fn () => commerceStock()->setOnHand((int) $this->product->getKey(), null, 2))
        ->toThrow(StockBelowReservedException::class);

    expect(StockItem::query()->where('product_id', $this->product->id)->value('on_hand'))->toBe(5);
});

it('answers a second checkout with the same key by returning the same order', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 1);

    $first = commercePlace($this->buyer, $quote, 'idem-1');
    $second = commercePlace($this->buyer, $quote, 'idem-1');

    expect($second->id)->toBe($first->id)
        ->and(Order::query()->count())->toBe(1)
        ->and(StockReservation::query()->count())->toBe(1);
});

it('lets a buyer read only their own order', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 1);
    $order = commercePlace($this->buyer, $quote, 'scope-1');

    $intruder = commerceBuyer('09121310041');

    expect(Order::query()->whereKey($order->id)->where('buyer_user_id', $intruder->id)->exists())->toBeFalse();

    Sanctum::actingAs($intruder);
    $this->getJson('/api/v1/orders/'.$order->id)->assertNotFound();

    Sanctum::actingAs($this->buyer);
    $this->getJson('/api/v1/orders/'.$order->id)
        ->assertOk()
        ->assertJsonPath('data.order_number', $order->order_number);
});
