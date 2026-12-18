<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Application\OrderStatusProjector;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplierA = commerceSupplier('09121610001');
    $this->supplierB = commerceSupplier('09121610002');
    $this->buyer = commerceBuyer('09121610003');
    $this->admin = catalogConsumer([RoleCode::Admin], '09121610004', 'مدیر بررسی');
    $this->marketer = catalogConsumer([RoleCode::Marketer], '09121610005', 'بازاریاب بررسی');
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketer->getKey()])->save();

    $this->productA = commerceProduct($this->supplierA, stock: 10);
    $this->productB = commerceProduct($this->supplierB, stock: 10, prices: ['consumer' => ['amount' => 500_000]]);
});

function advPaidOrder(User $buyer, array $products): array
{
    $quote = null;

    foreach ($products as $index => $product) {
        if ($index === 0) {
            $quote = commerceAddToCart($buyer, $product, 1);
        } else {
            $quote = commerceCart()->add($buyer, (int) $product->getKey(), null, 1);
        }
    }

    $order = commercePlace($buyer, $quote, 'adv-fulfil-'.uniqid());
    $payment = paymentsStart($buyer, $order, 'adv-pay-'.uniqid());
    fakeGatewayCapture($payment);
    $applied = paymentsCallback(['reference' => $payment->reference]);

    expect($applied->result)->toBe('applied');

    return [$order->fresh(['subOrders']), $payment->fresh()];
}

// ---------------------------------------------------------------------------
// 1. Transitions & waybill attacks
// ---------------------------------------------------------------------------

it('blocks transition skips, backwards, repeats, waybill edits after shipping, and invalid waybills via HTTP and service', function (): void {
    [$order] = advPaidOrder($this->buyer, [$this->productA]);
    $sub = $order->subOrders->sole();
    $service = app(FulfilmentService::class);

    // Skip paid -> shipped, paid -> delivered via HTTP.
    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => 'WB-SKIP'])
        ->assertStatus(409);

    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/orders/sub-orders/'.$sub->getKey().'/deliver')->assertStatus(409);

    // Confirm once -> ok; repeat confirm -> 409.
    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/confirm')->assertOk();
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/confirm')->assertStatus(409);

    // Skip confirmed -> delivered via HTTP.
    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/orders/sub-orders/'.$sub->getKey().'/deliver')->assertStatus(409);

    // Invalid waybills: empty, ASCII whitespace, Unicode NBSP / ZWSP, huge (> 64 chars).
    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => ''])
        ->assertStatus(422);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => '    '])
        ->assertStatus(422);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => str_repeat('W', 65)])
        ->assertStatus(422);

    $unicodeBlankRes = $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', [
        'waybill_number' => "\u{00A0}\u{200B}\u{00A0}",
    ]);
    expect(in_array($unicodeBlankRes->status(), [409, 422], true))->toBeTrue();
    expect($sub->fresh()->status)->toBe(SubOrder::STATUS_CONFIRMED)
        ->and($sub->fresh()->waybill_number)->toBeNull();

    expect(fn () => $service->ship($this->supplierA, $sub->fresh(), ''))->toThrow(SubOrderTransitionException::class);
    expect(fn () => $service->ship($this->supplierA, $sub->fresh(), "\u{00A0}\u{200B}"))->toThrow(SubOrderTransitionException::class);
    expect(fn () => $service->ship($this->supplierA, $sub->fresh(), str_repeat('W', 65)))->toThrow(SubOrderTransitionException::class);

    // Ship once -> ok; repeat ship / attempt to overwrite waybill -> 409 and waybill unchanged.
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => 'WB-ORIG'])
        ->assertOk()
        ->assertJsonPath('data.waybill_number', 'WB-ORIG');

    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => 'WB-TAMPER'])
        ->assertStatus(409);
    // Go backwards shipped -> confirmed -> 409.
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/confirm')->assertStatus(409);

    expect($sub->fresh()->waybill_number)->toBe('WB-ORIG')
        ->and($sub->fresh()->status)->toBe(SubOrder::STATUS_SHIPPED);

    // Deliver once -> ok; repeat deliver & backwards confirm/ship -> 409.
    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/orders/sub-orders/'.$sub->getKey().'/deliver')->assertOk();
    $this->postJson('/api/v1/orders/sub-orders/'.$sub->getKey().'/deliver')->assertStatus(409);

    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/confirm')->assertStatus(409);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', ['waybill_number' => 'WB-AFTER'])->assertStatus(409);

    expect($sub->fresh()->waybill_number)->toBe('WB-ORIG');
});

it('refuses fulfilment actions on refunded, unpaid, cancelled, or expired orders', function (): void {
    [$refundedOrder] = advPaidOrder($this->buyer, [$this->productA]);
    $refundedSub = $refundedOrder->subOrders->sole();
    $refundedOrder->forceFill(['payment_status' => Order::PAYMENT_REFUNDED])->save();

    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$refundedSub->getKey().'/confirm')->assertStatus(409);

    Sanctum::actingAs($this->admin, ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$refundedSub->getKey().'/cancel')->assertStatus(409);
    expect($refundedSub->fresh()->status)->toBe(SubOrder::STATUS_PAID)
        ->and(PaymentRefund::query()->where('order_id', $refundedOrder->getKey())->count())->toBe(0);

    // Unpaid sub-order & expired sub-order & cancelled sub-order cannot transition.
    $q = commerceAddToCart($this->buyer, $this->productA, 1);
    $unpaidOrder = commercePlace($this->buyer, $q, 'adv-unpaid-'.uniqid());
    $unpaidSub = $unpaidOrder->subOrders->sole();

    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$unpaidSub->getKey().'/confirm')->assertStatus(409);
    $this->postJson('/api/v1/supplier/sub-orders/'.$unpaidSub->getKey().'/ship', ['waybill_number' => 'WB-U'])->assertStatus(409);

    Sanctum::actingAs($this->admin, ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$unpaidSub->getKey().'/cancel')->assertStatus(409);

    SubOrder::query()->whereKey($unpaidSub->getKey())->update(['status' => SubOrder::STATUS_EXPIRED]);
    $unpaidOrder->forceFill(['status' => Order::STATUS_EXPIRED])->save();
    $this->postJson('/api/v1/admin/sub-orders/'.$unpaidSub->getKey().'/cancel')->assertStatus(409);

    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$unpaidSub->getKey().'/confirm')->assertStatus(409);
});

// ---------------------------------------------------------------------------
// 3. Cancel after delivered
// ---------------------------------------------------------------------------

it('refuses admin cancel after a sub-order is delivered with no refund or reversal', function (): void {
    [$order] = advPaidOrder($this->buyer, [$this->productA]);
    $sub = $order->subOrders->sole();
    $service = app(FulfilmentService::class);

    $service->confirm($this->supplierA, $sub);
    $service->ship($this->supplierA, $sub->fresh(), 'WB-DELIV');
    $service->deliver($this->buyer, $sub->fresh());

    $historyBefore = OrderStatusHistory::query()->where('sub_order_id', $sub->getKey())->count();
    $pointsBefore = commercePoints()->balanceFor($this->buyer);
    $commBefore = (int) Commission::query()->where('order_id', $order->getKey())->sum('amount');

    Sanctum::actingAs($this->admin, ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$sub->getKey().'/cancel')->assertStatus(409);

    expect($sub->fresh()->status)->toBe(SubOrder::STATUS_DELIVERED)
        ->and($order->fresh()->status)->toBe(Order::STATUS_DELIVERED)
        ->and(PaymentRefund::query()->where('order_id', $order->getKey())->count())->toBe(0)
        ->and(OrderStatusHistory::query()->where('sub_order_id', $sub->getKey())->count())->toBe($historyBefore)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe($pointsBefore)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe($commBefore);
});

// ---------------------------------------------------------------------------
// 4. Partial cancel, tier discount residual, rewards reversal, parent projection
// ---------------------------------------------------------------------------

it('refunds exact net paid share including tier discount residual and reverses only cancelled sub-order commission', function (): void {
    // Give buyer 50 points (4% tier discount = 400 bp) via prior points entry.
    commercePoints()->award($this->buyer, 50, 'seed_tier', 'seed:tier:residual:'.uniqid());

    // Both items at 10,012 Toman:
    // Order subtotal = 20,024; 4% = round(800.96) = 801; each line = round(400.48) = 400 -> allocated = 800.
    // Residual (+1 Toman) goes to first/largest item (Supplier A):
    //   SubOrder A total_amount = 9,611
    //   SubOrder B total_amount = 9,612
    //   Order grand_total_amount = 19,223
    $oddA = commerceProduct($this->supplierA, stock: 5, prices: ['consumer' => ['amount' => 10_012]]);
    $oddB = commerceProduct($this->supplierB, stock: 5, prices: ['consumer' => ['amount' => 10_012]]);

    [$order] = advPaidOrder($this->buyer, [$oddA, $oddB]);
    $subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->getKey());
    $subB = $order->subOrders->firstWhere('seller_user_id', $this->supplierB->getKey());

    expect((int) $subA->total_amount)->toBe(9_611)
        ->and((int) $subB->total_amount)->toBe(9_612)
        ->and((int) $order->grand_total_amount)->toBe(19_223);

    $service = app(FulfilmentService::class);
    $service->confirm($this->supplierB, $subB);
    $service->ship($this->supplierB, $subB->fresh(), 'WB-RESIDUAL-B');

    // Cancel SubOrder A (which carries the +1 Toman residual discount -> 9,611).
    $service->cancel($this->admin, $subA->fresh());

    $refund = PaymentRefund::query()->where('order_id', $order->getKey())->sole();
    expect((int) $refund->amount)->toBe(9_611)
        ->and($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_CANCELLED);

    // Supplier B delivers -> parent must remain partially_cancelled, never delivered.
    $service->deliver($this->buyer, $subB->fresh());
    expect($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_CANCELLED);

    // Commission on shipped/delivered SubOrder B stays intact (round(9,612 * 5%) = 481),
    // while cancelled SubOrder A's commission (481) is reversed to 0.
    expect((int) Commission::query()->where('sub_order_id', $subB->getKey())->sum('amount'))->toBe(481)
        ->and((int) Commission::query()->where('sub_order_id', $subA->getKey())->sum('amount'))->toBe(0);
});

it('refunds full order total and reverses all points and commissions when both sub-orders are cancelled sequentially', function (): void {
    [$order] = advPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->getKey());
    $subB = $order->subOrders->firstWhere('seller_user_id', $this->supplierB->getKey());

    expect(commercePoints()->balanceFor($this->buyer))->toBe(150) // (1,000,000 + 500,000) / 10,000
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(75_000);

    $service = app(FulfilmentService::class);
    $service->cancel($this->admin, $subA);

    expect((int) PaymentRefund::query()->where('order_id', $order->getKey())->sole()->amount)->toBe(1_000_000)
        ->and((int) Commission::query()->where('sub_order_id', $subA->getKey())->sum('amount'))->toBe(0)
        ->and((int) Commission::query()->where('sub_order_id', $subB->getKey())->sum('amount'))->toBe(25_000)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe(50)
        ->and($order->fresh()->status)->toBe(Order::STATUS_PARTIALLY_CANCELLED);

    $service->cancel($this->admin, $subB->fresh());

    $refund = PaymentRefund::query()->where('order_id', $order->getKey())->sole();
    expect((int) $refund->amount)->toBe(1_500_000)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe(0)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0)
        ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED)
        ->and($order->fresh()->payment_status)->toBe(Order::PAYMENT_REFUNDED);
});

it('never projects parent status as delivered while any sub-order is not delivered', function (): void {
    $projector = app(OrderStatusProjector::class);

    expect($projector->project(['delivered', 'paid']))->not->toBe(Order::STATUS_DELIVERED)
        ->and($projector->project(['delivered', 'confirmed']))->not->toBe(Order::STATUS_DELIVERED)
        ->and($projector->project(['delivered', 'shipped']))->not->toBe(Order::STATUS_DELIVERED)
        ->and($projector->project(['delivered', 'cancelled']))->toBe(Order::STATUS_PARTIALLY_CANCELLED)
        ->and($projector->project(['delivered', 'expired']))->not->toBe(Order::STATUS_DELIVERED)
        ->and($projector->project(['shipped', 'expired']))->not->toBe(Order::STATUS_SHIPPED)
        ->and($projector->project(['delivered', 'delivered']))->toBe(Order::STATUS_DELIVERED);
});

// ---------------------------------------------------------------------------
// 5. Authorization, dual-role, deactivated/re-levelled, mass assignment
// ---------------------------------------------------------------------------

it('isolates dual-role supplier-buyer and blocks deactivated, re-levelled, and unprivileged actors', function (): void {
    // Dual-role user holds both Supplier and Consumer roles.
    $dual = catalogConsumer([RoleCode::Consumer, RoleCode::Supplier], '09121610099', 'تأمین‌کننده خریدار');
    $dualProduct = commerceProduct($dual, stock: 5);

    // Order 1: dual buys from supplier B.
    [$orderBoughtByDual] = advPaidOrder($dual, [$this->productB]);
    $subFromB = $orderBoughtByDual->subOrders->sole();

    // Order 2: buyer buys from dual.
    [$orderSoldByDual] = advPaidOrder($this->buyer, [$dualProduct]);
    $subSoldByDual = $orderSoldByDual->subOrders->sole();

    Sanctum::actingAs($dual, ['identity:read']);
    // Dual cannot touch Supplier B's sub-order via supplier endpoints.
    $this->getJson('/api/v1/supplier/sub-orders/'.$subFromB->getKey())->assertNotFound();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subFromB->getKey().'/confirm')->assertNotFound();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subFromB->getKey().'/ship', ['waybill_number' => 'WB-D1'])->assertNotFound();
    // Dual cannot read buyer's parent order for Order 2 via buyer endpoint.
    $this->getJson('/api/v1/orders/'.$orderSoldByDual->getKey())->assertNotFound();
    // Dual cannot mark Order 2 (sold by dual to buyer) as delivered.
    app(FulfilmentService::class)->confirm($dual, $subSoldByDual);
    app(FulfilmentService::class)->ship($dual, $subSoldByDual->fresh(), 'WB-DUAL');
    $this->postJson('/api/v1/orders/sub-orders/'.$subSoldByDual->getKey().'/deliver')->assertNotFound();

    // Dual CAN mark their own purchased Order 1 delivered after B ships it.
    app(FulfilmentService::class)->confirm($this->supplierB, $subFromB);
    app(FulfilmentService::class)->ship($this->supplierB, $subFromB->fresh(), 'WB-FROM-B');
    $this->postJson('/api/v1/orders/sub-orders/'.$subFromB->getKey().'/deliver')->assertOk();

    // Deactivated supplier cannot list, show, confirm, or ship via HTTP or service.
    [$orderForDeactivated] = advPaidOrder($this->buyer, [$this->productA]);
    $subDeact = $orderForDeactivated->subOrders->sole();

    $staleSupplierA = $this->supplierA->fresh();
    $staleSupplierA->roles; // warm in-memory role cache
    $this->supplierA->forceFill(['is_active' => false])->save();

    Sanctum::actingAs($this->supplierA->fresh(), ['identity:read']);
    $this->getJson('/api/v1/supplier/sub-orders')->assertForbidden();
    $this->getJson('/api/v1/supplier/sub-orders/'.$subDeact->getKey())->assertForbidden();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subDeact->getKey().'/confirm')->assertForbidden();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subDeact->getKey().'/ship', ['waybill_number' => 'WB-DEACT'])->assertForbidden();

    expect(fn () => app(FulfilmentService::class)->confirm($staleSupplierA, $subDeact))
        ->toThrow(HttpException::class);

    // Reactivate supplier A, then re-level (revoke Supplier role, keep Consumer) -> blocked even with stale model.
    $this->supplierA->forceFill(['is_active' => true])->save();
    $this->supplierA->assignRole(RoleCode::Consumer);
    $this->supplierA->revokeRole(RoleCode::Supplier);

    Sanctum::actingAs($this->supplierA->fresh(), ['identity:read']);
    $this->getJson('/api/v1/supplier/sub-orders')->assertForbidden();
    $this->postJson('/api/v1/supplier/sub-orders/'.$subDeact->getKey().'/confirm')->assertForbidden();

    expect(fn () => app(FulfilmentService::class)->confirm($staleSupplierA, $subDeact))
        ->toThrow(HttpException::class);

    // Normal user (and non-existent sub-order ID) calling admin cancel gets 403, never 404 or 200.
    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$subDeact->getKey().'/cancel')->assertForbidden();
    $this->postJson('/api/v1/admin/sub-orders/99999999/cancel')->assertForbidden();

    // Deactivated admin cannot cancel or deliver.
    $this->admin->forceFill(['is_active' => false])->save();
    Sanctum::actingAs($this->admin->fresh(), ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$subDeact->getKey().'/cancel')->assertForbidden();
    $this->postJson('/api/v1/orders/sub-orders/'.$subDeact->getKey().'/deliver')->assertForbidden();

    // Deactivated buyer cannot deliver.
    $this->buyer->forceFill(['is_active' => false])->save();
    Sanctum::actingAs($this->buyer->fresh(), ['identity:read']);
    $this->postJson('/api/v1/orders/sub-orders/'.$subDeact->getKey().'/deliver')->assertForbidden();
});

it('ignores mass assignment of status, actor, ownership, and money fields across all endpoints', function (): void {
    [$order] = advPaidOrder($this->buyer, [$this->productA]);
    $sub = $order->subOrders->sole();
    $originalSellerId = (int) $sub->seller_user_id;
    $originalTotal = (int) $sub->total_amount;

    Sanctum::actingAs($this->supplierA, ['identity:read']);
    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/confirm', [
        'status' => SubOrder::STATUS_DELIVERED,
        'actor_type' => OrderStatusHistory::ACTOR_ADMIN,
        'actor_id' => $this->admin->getKey(),
        'seller_user_id' => $this->supplierB->getKey(),
        'total_amount' => 1,
        'waybill_number' => 'WB-SNEAKY',
        'delivered_at' => '2020-01-01T00:00:00Z',
    ])->assertOk()->assertJsonPath('data.status', SubOrder::STATUS_CONFIRMED);

    $afterConfirm = $sub->fresh();
    expect($afterConfirm->status)->toBe(SubOrder::STATUS_CONFIRMED)
        ->and((int) $afterConfirm->seller_user_id)->toBe($originalSellerId)
        ->and((int) $afterConfirm->total_amount)->toBe($originalTotal)
        ->and($afterConfirm->waybill_number)->toBeNull()
        ->and($afterConfirm->delivered_at)->toBeNull();

    $confirmHistory = OrderStatusHistory::query()
        ->where('sub_order_id', $sub->getKey())
        ->where('to_status', SubOrder::STATUS_CONFIRMED)
        ->sole();
    expect($confirmHistory->actor_type)->toBe(OrderStatusHistory::ACTOR_SUPPLIER)
        ->and((int) $confirmHistory->actor_id)->toBe((int) $this->supplierA->getKey());

    $this->postJson('/api/v1/supplier/sub-orders/'.$sub->getKey().'/ship', [
        'waybill_number' => 'WB-CLEAN',
        'status' => SubOrder::STATUS_DELIVERED,
        'actor_type' => OrderStatusHistory::ACTOR_BUYER,
        'actor_id' => $this->buyer->getKey(),
    ])->assertOk()->assertJsonPath('data.status', SubOrder::STATUS_SHIPPED);

    Sanctum::actingAs($this->buyer, ['identity:read']);
    $this->postJson('/api/v1/orders/sub-orders/'.$sub->getKey().'/deliver', [
        'status' => SubOrder::STATUS_CANCELLED,
        'actor_type' => OrderStatusHistory::ACTOR_ADMIN,
        'actor_id' => $this->admin->getKey(),
    ])->assertOk()->assertJsonPath('data.status', SubOrder::STATUS_DELIVERED);

    $deliverHistory = OrderStatusHistory::query()
        ->where('sub_order_id', $sub->getKey())
        ->where('to_status', SubOrder::STATUS_DELIVERED)
        ->sole();
    expect($deliverHistory->actor_type)->toBe(OrderStatusHistory::ACTOR_BUYER)
        ->and((int) $deliverHistory->actor_id)->toBe((int) $this->buyer->getKey());

    // Also test mass assignment on admin cancel.
    [$order2] = advPaidOrder($this->buyer, [$this->productA]);
    $sub2 = $order2->subOrders->sole();
    Sanctum::actingAs($this->admin, ['identity:read']);
    $this->postJson('/api/v1/admin/sub-orders/'.$sub2->getKey().'/cancel', [
        'status' => SubOrder::STATUS_DELIVERED,
        'actor_type' => OrderStatusHistory::ACTOR_BUYER,
        'actor_id' => $this->buyer->getKey(),
        'total_amount' => 99_999_999,
    ])->assertOk()->assertJsonPath('data.status', SubOrder::STATUS_CANCELLED);

    $cancelHistory = OrderStatusHistory::query()
        ->where('sub_order_id', $sub2->getKey())
        ->where('to_status', SubOrder::STATUS_CANCELLED)
        ->sole();
    expect($cancelHistory->actor_type)->toBe(OrderStatusHistory::ACTOR_ADMIN)
        ->and((int) $cancelHistory->actor_id)->toBe((int) $this->admin->getKey())
        ->and((int) PaymentRefund::query()->where('order_id', $order2->getKey())->sole()->amount)->toBe((int) $sub2->total_amount);
});

// ---------------------------------------------------------------------------
// 6. Data atomicity: state change <-> audit history row in one transaction
// ---------------------------------------------------------------------------

it('rolls back sub-order status when history insertion fails and rolls back history when downstream fails', function (): void {
    [$order] = advPaidOrder($this->buyer, [$this->productA]);
    $sub = $order->subOrders->sole();
    $service = app(FulfilmentService::class);

    // 1) History row write fails (duplicate transition_key collision) -> sub-order must NOT change state.
    OrderStatusHistory::query()->create([
        'order_id' => $order->getKey(),
        'sub_order_id' => $sub->getKey(),
        'from_status' => SubOrder::STATUS_PAID,
        'to_status' => SubOrder::STATUS_CONFIRMED,
        'actor_type' => OrderStatusHistory::ACTOR_SYSTEM,
        'reason_code' => 'preexisting_collision',
        'transition_key' => 'sub_order:'.$sub->getKey().':paid:confirmed',
        'occurred_at' => now(),
    ]);

    expect(fn () => $service->confirm($this->supplierA, $sub))->toThrow(UniqueConstraintViolationException::class);
    expect($sub->fresh()->status)->toBe(SubOrder::STATUS_PAID)
        ->and($sub->fresh()->confirmed_at)->toBeNull();

    // 2) Downstream refund failure after history row creation -> BOTH sub-order status AND history roll back.
    [$order2, $payment2] = advPaidOrder($this->buyer, [$this->productA]);
    $sub2 = $order2->subOrders->sole();
    $payment2->forceFill(['application_status' => 'late_capture'])->save();

    expect(fn () => $service->cancel($this->admin, $sub2))->toThrow(SubOrderTransitionException::class);

    expect($sub2->fresh()->status)->toBe(SubOrder::STATUS_PAID)
        ->and($sub2->fresh()->cancelled_at)->toBeNull()
        ->and(OrderStatusHistory::query()->where('sub_order_id', $sub2->getKey())->where('to_status', SubOrder::STATUS_CANCELLED)->count())->toBe(0);
});
