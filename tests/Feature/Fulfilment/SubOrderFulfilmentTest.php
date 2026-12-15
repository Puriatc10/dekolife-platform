<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplierA = commerceSupplier('09121510001');
    $this->supplierB = commerceSupplier('09121510002');
    $this->buyer = commerceBuyer('09121510003');
    $this->admin = catalogConsumer([RoleCode::Admin], '09121510004', 'مدیر هفتهٔ پنجم');
    $this->productA = commerceProduct($this->supplierA, stock: 5);
    $this->productB = commerceProduct($this->supplierB, stock: 5, prices: ['consumer' => ['amount' => 500_000]]);
});

function fulfilmentPaidOrder(User $buyer, array $products): array
{
    $quote = null;

    foreach ($products as $index => $product) {
        if ($index === 0) {
            $quote = commerceAddToCart($buyer, $product, 1);
        } else {
            $quote = commerceCart()->add($buyer, (int) $product->getKey(), null, 1);
        }
    }

    $order = commercePlace($buyer, $quote, 'fulfil-'.uniqid());
    $payment = paymentsStart($buyer, $order, 'pay-'.uniqid());
    fakeGatewayCapture($payment);
    $applied = paymentsCallback(['reference' => $payment->reference]);

    expect($applied->result)->toBe('applied');

    return [$order->fresh(['subOrders']), $payment->fresh()];
}

it('walks the allowed paid -> confirmed -> shipped -> delivered transitions and records audit', function (): void {
    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA]);
    $subOrder = $order->subOrders->sole();
    $service = app(FulfilmentService::class);

    expect($subOrder->status)->toBe(SubOrder::STATUS_PAID);

    $confirmed = $service->confirm($this->supplierA, $subOrder);
    expect($confirmed->status)->toBe(SubOrder::STATUS_CONFIRMED)
        ->and($confirmed->confirmed_at)->not->toBeNull();

    $shipped = $service->ship($this->supplierA, $confirmed, 'WB-1001');
    expect($shipped->status)->toBe(SubOrder::STATUS_SHIPPED)
        ->and($shipped->waybill_number)->toBe('WB-1001')
        ->and($shipped->shipped_at)->not->toBeNull();

    $delivered = $service->deliver($this->buyer, $shipped);
    expect($delivered->status)->toBe(SubOrder::STATUS_DELIVERED)
        ->and($delivered->delivered_at)->not->toBeNull();

    $history = OrderStatusHistory::query()
        ->where('sub_order_id', $subOrder->getKey())
        ->orderBy('id')
        ->get();

    expect($history)->toHaveCount(4)
        ->and($history->pluck('to_status')->all())->toBe(['paid', 'confirmed', 'shipped', 'delivered'])
        ->and($history->pluck('actor_type')->all())->toBe(['system', 'supplier', 'supplier', 'buyer'])
        ->and($history->every(static fn (OrderStatusHistory $row): bool => $row->occurred_at !== null))->toBeTrue();

    $confirmRow = $history->firstWhere('to_status', 'confirmed');
    expect((int) $confirmRow->actor_id)->toBe((int) $this->supplierA->getKey())
        ->and($confirmRow->occurred_at)->not->toBeNull();

    expect($history->firstWhere('to_status', 'shipped')->metadata_json['waybill_number'])->toBe('WB-1001');
});

it('refuses every forbidden transition with 409', function (): void {
    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA]);
    $subOrder = $order->subOrders->sole();
    $service = app(FulfilmentService::class);

    $states = ['paid', 'confirmed', 'shipped', 'delivered', 'cancelled', 'expired'];
    $targets = ['confirmed', 'shipped', 'delivered', 'cancelled'];
    $allowed = [
        'paid->confirmed' => true,
        'paid->cancelled' => true,
        'confirmed->shipped' => true,
        'shipped->delivered' => true,
    ];

    foreach ($states as $from) {
        SubOrder::query()->whereKey($subOrder->getKey())->update(['status' => $from]);

        foreach ($targets as $to) {
            if (isset($allowed[$from.'->'.$to])) {
                continue;
            }

            $fresh = $subOrder->fresh();

            try {
                match ($to) {
                    'confirmed' => $service->confirm($this->supplierA, $fresh),
                    'shipped' => $service->ship($this->supplierA, $fresh, 'WB-FORBID'),
                    'delivered' => $service->deliver($this->buyer, $fresh),
                    'cancelled' => $service->cancel($this->admin, $fresh),
                };
                $this->fail("Transition {$from} -> {$to} should have been refused");
            } catch (SubOrderTransitionException $e) {
                expect($e->httpStatus())->toBe(409)
                    ->and($e->errorCode())->toBe('order_transition_not_allowed');
            }

            expect($subOrder->fresh()->status)->toBe($from);
        }
    }

    // Also refuse transitions out of awaiting_payment.
    SubOrder::query()->whereKey($subOrder->getKey())->update(['status' => SubOrder::STATUS_AWAITING_PAYMENT]);

    foreach ([
        fn () => $service->confirm($this->supplierA, $subOrder->fresh()),
        fn () => $service->ship($this->supplierA, $subOrder->fresh(), 'WB-1'),
        fn () => $service->deliver($this->buyer, $subOrder->fresh()),
        fn () => $service->cancel($this->admin, $subOrder->fresh()),
    ] as $attempt) {
        expect($attempt)->toThrow(SubOrderTransitionException::class);
    }
});

it('refuses shipping without a waybill number', function (): void {
    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA]);
    $subOrder = $order->subOrders->sole();
    $service = app(FulfilmentService::class);

    $service->confirm($this->supplierA, $subOrder);

    Sanctum::actingAs($this->supplierA, ['identity:read']);

    $this->postJson('/api/v1/supplier/sub-orders/'.$subOrder->getKey().'/ship', [])
        ->assertStatus(422);

    expect(fn () => $service->ship($this->supplierA, $subOrder->fresh(), '   '))
        ->toThrow(SubOrderTransitionException::class);

    expect($subOrder->fresh()->status)->toBe(SubOrder::STATUS_CONFIRMED);
});

it('keeps supplier A out of supplier B sub-order with 404 and buyers out of confirm/ship', function (): void {
    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->getKey());
    $subB = $order->subOrders->firstWhere('seller_user_id', $this->supplierB->getKey());

    Sanctum::actingAs($this->supplierA, ['identity:read']);

    $this->postJson('/api/v1/supplier/sub-orders/'.$subB->getKey().'/confirm')->assertNotFound();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subB->getKey().'/ship', ['waybill_number' => 'WB-X'])->assertNotFound();
    $this->getJson('/api/v1/supplier/sub-orders/'.$subB->getKey())->assertNotFound();

    $list = $this->getJson('/api/v1/supplier/sub-orders')->assertOk()->json('data');
    expect(collect($list)->pluck('public_id')->all())->toBe([$subA->public_id]);

    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$subA->getKey().'/confirm')->assertForbidden();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subA->getKey().'/ship', ['waybill_number' => 'WB-X'])->assertForbidden();

    // Another buyer cannot mark someone else's sub-order delivered.
    $intruder = commerceBuyer('09121510005');
    Sanctum::actingAs($intruder, ['identity:read']);
    $this->postJson('/api/v1/orders/sub-orders/'.$subA->getKey().'/deliver')->assertNotFound();
});

it('cancels a paid sub-order once with one refund and one rewards reversal', function (): void {
    $marketer = catalogConsumer([RoleCode::Marketer], '09121510006', 'بازاریاب هفتهٔ پنجم');
    $this->buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA]);
    $subOrder = $order->subOrders->sole();

    expect(PaymentRefund::query()->count())->toBe(0)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe(100);

    Sanctum::actingAs($this->admin, ['identity:read']);

    $this->postJson('/api/v1/admin/sub-orders/'.$subOrder->getKey().'/cancel')
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $refund = PaymentRefund::query()->sole();

    expect((int) $refund->amount)->toBe((int) $subOrder->total_amount)
        ->and($refund->reason_code)->toBe(PaymentRefund::REASON_CANCELLATION)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe(0)
        ->and(PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:reverse')->count())->toBe(1)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0)
        ->and(Commission::query()->where('order_id', $order->getKey())->where('entry_type', Commission::ENTRY_REVERSE)->count())->toBe(1)
        ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED);

    // A repeat cancel is refused and posts nothing more.
    $this->postJson('/api/v1/admin/sub-orders/'.$subOrder->getKey().'/cancel')->assertStatus(409);

    expect(PaymentRefund::query()->count())->toBe(1)
        ->and(PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:reverse')->count())->toBe(1)
        ->and(Commission::query()->where('order_id', $order->getKey())->where('entry_type', Commission::ENTRY_REVERSE)->count())->toBe(1);

    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$subOrder->getKey().'/cancel')->assertForbidden();
});

it('projects the parent status from the sub-orders and shows buyers per-supplier status', function (): void {
    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->getKey());
    $subB = $order->subOrders->firstWhere('seller_user_id', $this->supplierB->getKey());
    $service = app(FulfilmentService::class);

    expect($order->fresh()->status)->toBe(Order::STATUS_PAID);

    $service->confirm($this->supplierA, $subA);
    expect($order->fresh()->status)->toBe(Order::STATUS_PROCESSING);

    $service->confirm($this->supplierB, $subB);
    expect($order->fresh()->status)->toBe(Order::STATUS_PROCESSING);

    $service->ship($this->supplierA, $subA->fresh(), 'WB-A');
    expect($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_SHIPPED);

    $service->deliver($this->buyer, $subA->fresh());
    expect($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_DELIVERED);

    $service->ship($this->supplierB, $subB->fresh(), 'WB-B');
    expect($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_DELIVERED);

    $service->deliver($this->admin, $subB->fresh());
    expect($order->fresh()->status)->toBe(Order::STATUS_DELIVERED);

    Sanctum::actingAs($this->buyer, ['identity:read']);

    $payload = $this->getJson('/api/v1/orders/'.$order->getKey())
        ->assertOk()
        ->json('data');

    expect($payload['status'])->toBe(Order::STATUS_DELIVERED)
        ->and(collect($payload['sub_orders'])->pluck('status')->unique()->values()->all())->toBe(['delivered'])
        ->and(collect($payload['sub_orders'])->pluck('waybill_number')->sort()->values()->all())->toBe(['WB-A', 'WB-B']);
});

it('projects partially cancelled when one of two paid sub-orders is cancelled', function (): void {
    [$order] = fulfilmentPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->getKey());

    app(FulfilmentService::class)->cancel($this->admin, $subA);

    expect($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_CANCELLED)
        ->and(PaymentRefund::query()->count())->toBe(1);
});
