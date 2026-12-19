<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplierA = catalogSupplier('09121610001', 'تأمین‌کنندهٔ الف');
    $this->supplierB = catalogSupplier('09121610002', 'تأمین‌کنندهٔ ب');
    $this->buyer = commerceBuyer('09121610003');
    $this->otherBuyer = commerceBuyer('09121610004');
    $this->admin = catalogConsumer([RoleCode::Admin], '09121610005', 'مدیر پنل');

    $this->productA = commerceProduct($this->supplierA, stock: 20, prices: ['consumer' => ['amount' => 1_000_000]]);
    $this->productB = commerceProduct($this->supplierB, stock: 20, prices: ['consumer' => ['amount' => 500_000]]);

    [$order] = panelsPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $order->load(['subOrders.items']);
    [$otherOrder] = panelsPaidOrder($this->otherBuyer, [$this->productA]);
    $otherOrder->load(['subOrders']);

    $this->order = $order;
    $this->otherOrder = $otherOrder;
    $this->subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->id);
    $this->subB = $order->subOrders->firstWhere('seller_user_id', $this->supplierB->id);
    $this->otherSub = $otherOrder->subOrders->first();
});

it('lists only the buyer own orders and refuses other roles', function (): void {
    panelsGet($this->buyer, '/account/orders', panelsBuyerSession())
        ->assertOk()
        ->assertSee($this->order->order_number)
        ->assertDontSee($this->otherOrder->order_number)
        ->assertDontSee($this->otherBuyer->name);

    panelsGet($this->supplierA, '/account/orders', panelsSupplierSession())->assertForbidden();
    panelsGet($this->admin, '/account/orders', panelsAdminSession())->assertForbidden();
});

it('shows buyer order detail with per-supplier status and waybill and 404 for foreign orders', function (): void {
    panelsGet($this->buyer, '/account/orders/'.$this->order->id, panelsBuyerSession())
        ->assertOk()
        ->assertSee($this->supplierA->name)
        ->assertSee($this->supplierB->name)
        ->assertSee($this->subA->sub_order_number)
        ->assertSee($this->subB->sub_order_number)
        ->assertDontSee($this->otherOrder->order_number)
        ->assertDontSee('/account/orders/'.$this->order->id.'/sub-orders/'.$this->subA->id.'/deliver');

    panelsConfirmAndShip($this->supplierA, $this->subA->id, 'WB-BUYER-1');

    panelsGet($this->buyer, '/account/orders/'.$this->order->id, panelsBuyerSession())
        ->assertOk()
        ->assertSee('WB-BUYER-1')
        ->assertSee('/account/orders/'.$this->order->id.'/sub-orders/'.$this->subA->id.'/deliver')
        ->assertDontSee('/account/orders/'.$this->order->id.'/sub-orders/'.$this->subB->id.'/deliver');

    panelsGet($this->buyer, '/account/orders/'.$this->otherOrder->id, panelsBuyerSession())
        ->assertNotFound();

    panelsGet($this->supplierA, '/account/orders/'.$this->order->id, panelsSupplierSession())
        ->assertForbidden();
});

it('marks delivered only for the owning buyer on a shipped sub-order and refuses forbidden endpoints', function (): void {
    $uri = '/account/orders/'.$this->order->id.'/sub-orders/'.$this->subA->id.'/deliver';

    panelsPost($this->buyer, $uri, panelsBuyerSession())
        ->assertSessionHasErrors('sub_order');
    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_PAID);

    panelsPost($this->supplierA, $uri, panelsSupplierSession())->assertForbidden();
    panelsPost($this->admin, $uri, panelsAdminSession())->assertForbidden();

    panelsPost($this->otherBuyer, $uri, panelsBuyerSession())->assertNotFound();

    panelsPost(
        $this->buyer,
        '/account/orders/'.$this->order->id.'/sub-orders/'.$this->otherSub->id.'/deliver',
        panelsBuyerSession(),
    )->assertNotFound();

    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_PAID);

    panelsConfirmAndShip($this->supplierA, $this->subA->id, 'WB-BUYER-2');

    panelsPost($this->buyer, $uri, panelsBuyerSession())->assertRedirect();
    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_DELIVERED);
});
