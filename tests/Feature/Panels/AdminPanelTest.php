<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->admin = catalogConsumer([RoleCode::Admin], '09121620001', 'مدیر سامانه');
    $this->supplier = catalogSupplier('09121620002', 'تأمین‌کنندهٔ آزمون');
    $this->supplierB = catalogSupplier('09121620004', 'تأمین‌کنندهٔ دوم آزمون');
    $this->buyer = commerceBuyer('09121620003');

    $this->productA = commerceProduct($this->supplier, stock: 20, prices: ['consumer' => ['amount' => 1_000_000]]);
    $this->productB = commerceProduct($this->supplierB, stock: 20, prices: ['consumer' => ['amount' => 500_000]]);

    [$order, $payment] = panelsPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $order->load(['subOrders.items']);

    $this->order = $order;
    $this->payment = $payment;
    $this->subA = $order->subOrders[0];
    $this->subB = $order->subOrders[1];
});

it('shows the admin users page and refuses non-admins', function (): void {
    panelsGet($this->admin, '/admin/users', panelsAdminSession())
        ->assertOk()
        ->assertSee($this->buyer->name)
        ->assertSee($this->supplier->name);

    panelsGet($this->buyer, '/admin/users', panelsBuyerSession())->assertForbidden();
    panelsGet($this->supplier, '/admin/users', panelsSupplierSession())->assertForbidden();
});

it('approves and deactivates users while refusing forbidden calls', function (): void {
    $this->buyer->forceFill(['is_active' => false])->save();

    panelsPost($this->admin, '/admin/users/'.$this->buyer->id.'/approve', panelsAdminSession())
        ->assertRedirect();
    expect($this->buyer->fresh()->is_active)->toBeTrue();

    panelsPost($this->admin, '/admin/users/'.$this->buyer->id.'/deactivate', panelsAdminSession())
        ->assertRedirect();
    expect($this->buyer->fresh()->is_active)->toBeFalse();

    panelsPost($this->admin, '/admin/users/'.$this->admin->id.'/deactivate', panelsAdminSession())
        ->assertSessionHasErrors('user');
    expect($this->admin->fresh()->is_active)->toBeTrue();

    panelsPost($this->supplier, '/admin/users/'.$this->buyer->id.'/approve', panelsSupplierSession())
        ->assertForbidden();
    expect($this->buyer->fresh()->is_active)->toBeFalse();

    panelsPost($this->admin, '/admin/users/999999/approve', panelsAdminSession())
        ->assertNotFound();
});

it('shows the admin orders list and refuses non-admins', function (): void {
    panelsGet($this->admin, '/admin/orders', panelsAdminSession())
        ->assertOk()
        ->assertSee($this->order->order_number)
        ->assertSee($this->buyer->name);

    panelsGet($this->buyer, '/admin/orders', panelsBuyerSession())->assertForbidden();
    panelsGet($this->supplier, '/admin/orders', panelsSupplierSession())->assertForbidden();
});

it('shows the admin order detail and returns 404 for a missing order', function (): void {
    panelsGet($this->admin, '/admin/orders/'.$this->order->id, panelsAdminSession())
        ->assertOk()
        ->assertSee($this->subA->sub_order_number)
        ->assertSee($this->subB->sub_order_number);

    panelsGet($this->buyer, '/admin/orders/'.$this->order->id, panelsBuyerSession())->assertForbidden();
    panelsGet($this->admin, '/admin/orders/999999', panelsAdminSession())->assertNotFound();
});

it('shows the admin sub-orders list and refuses non-admins', function (): void {
    panelsGet($this->admin, '/admin/sub-orders', panelsAdminSession())
        ->assertOk()
        ->assertSee($this->subA->sub_order_number)
        ->assertSee($this->subB->sub_order_number);

    panelsGet($this->buyer, '/admin/sub-orders', panelsBuyerSession())->assertForbidden();
    panelsGet($this->supplier, '/admin/sub-orders', panelsSupplierSession())->assertForbidden();
});

it('shows the admin sub-order detail with the cancel form and refuses forbidden roles', function (): void {
    panelsGet($this->admin, '/admin/sub-orders/'.$this->subA->id, panelsAdminSession())
        ->assertOk()
        ->assertSee($this->buyer->mobile)
        ->assertSee($this->productA->sku)
        ->assertSee('/admin/sub-orders/'.$this->subA->id.'/cancel')
        ->assertSee('required');

    panelsGet($this->supplier, '/admin/sub-orders/'.$this->subA->id, panelsSupplierSession())
        ->assertForbidden();
    panelsGet($this->admin, '/admin/sub-orders/999999', panelsAdminSession())
        ->assertNotFound();
});

it('cancels a paid sub-order only with a reason and refuses forbidden calls', function (): void {
    $uri = '/admin/sub-orders/'.$this->subA->id.'/cancel';

    panelsPost($this->admin, $uri, panelsAdminSession(), [])
        ->assertSessionHasErrors('reason');
    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_PAID)
        ->and(PaymentRefund::query()->count())->toBe(0);

    panelsPost($this->supplier, $uri, panelsSupplierSession(), ['reason' => 'x'])->assertForbidden();
    panelsPost($this->buyer, $uri, panelsBuyerSession(), ['reason' => 'x'])->assertForbidden();
    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_PAID);

    panelsPost($this->admin, $uri, panelsAdminSession(), ['reason' => 'درخواست مشتری'])
        ->assertRedirect();

    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_CANCELLED)
        ->and(PaymentRefund::query()->count())->toBe(1);

    $this->assertDatabaseHas('adm_audit_logs', ['event' => 'admin.sub_order.cancel_reason']);

    panelsPost($this->admin, $uri, panelsAdminSession(), ['reason' => 'تکرار'])
        ->assertSessionHasErrors('sub_order');
    expect(PaymentRefund::query()->count())->toBe(1);
});

it('shows the admin payments list read-only and refuses non-admins', function (): void {
    panelsGet($this->admin, '/admin/payments', panelsAdminSession())
        ->assertOk()
        ->assertSee($this->payment->reference);

    panelsGet($this->buyer, '/admin/payments', panelsBuyerSession())->assertForbidden();
    panelsGet($this->supplier, '/admin/payments', panelsSupplierSession())->assertForbidden();
});

it('shows the admin refunds list read-only and refuses non-admins', function (): void {
    panelsPost($this->admin, '/admin/sub-orders/'.$this->subA->id.'/cancel', panelsAdminSession(), [
        'reason' => 'آزمون بازپرداخت',
    ])->assertRedirect();

    $refund = PaymentRefund::query()->sole();

    panelsGet($this->admin, '/admin/refunds', panelsAdminSession())
        ->assertOk()
        ->assertSee($refund->reference)
        ->assertSee('cancellation');

    panelsGet($this->buyer, '/admin/refunds', panelsBuyerSession())->assertForbidden();
    panelsGet($this->supplier, '/admin/refunds', panelsSupplierSession())->assertForbidden();
});

it('shows the admin counters page and refuses non-admins', function (): void {
    panelsGet($this->admin, '/admin/counters', panelsAdminSession())
        ->assertOk()
        ->assertSee('کاربران')
        ->assertSee('سفارش‌ها')
        ->assertSee('بازپرداخت‌ها');

    panelsGet($this->buyer, '/admin/counters', panelsBuyerSession())->assertForbidden();
    panelsGet($this->supplier, '/admin/counters', panelsSupplierSession())->assertForbidden();
});
