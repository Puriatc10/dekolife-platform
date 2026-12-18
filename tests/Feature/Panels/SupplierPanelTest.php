<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplierA = catalogSupplier('09121600001', 'تأمین‌کنندهٔ اول');
    $this->supplierB = catalogSupplier('09121600002', 'تأمین‌کنندهٔ دوم');
    $this->buyer = commerceBuyer('09121600003');
    $this->admin = catalogConsumer([RoleCode::Admin], '09121600004', 'مدیر پنل');

    $this->productA = commerceProduct($this->supplierA, stock: 20, prices: ['consumer' => ['amount' => 1_000_000]]);
    $this->productB = commerceProduct($this->supplierB, stock: 20, prices: ['consumer' => ['amount' => 500_000]]);

    [$order] = panelsPaidOrder($this->buyer, [$this->productA, $this->productB]);
    $order->load(['subOrders.items']);

    $this->order = $order;
    $this->subA = $order->subOrders->firstWhere('seller_user_id', $this->supplierA->id);
    $this->subB = $order->subOrders->firstWhere('seller_user_id', $this->supplierB->id);
});

it('lists only the supplier own sub-orders and filters by status', function (): void {
    panelsGet($this->supplierA, '/supplier/sub-orders', panelsSupplierSession())
        ->assertOk()
        ->assertSee($this->subA->sub_order_number)
        ->assertDontSee($this->subB->sub_order_number);

    panelsGet($this->supplierA, '/supplier/sub-orders?status=paid', panelsSupplierSession())
        ->assertOk()
        ->assertSee($this->subA->sub_order_number);

    panelsGet($this->supplierA, '/supplier/sub-orders?status=shipped', panelsSupplierSession())
        ->assertOk()
        ->assertDontSee($this->subA->sub_order_number);

    panelsGet($this->buyer, '/supplier/sub-orders', panelsBuyerSession())->assertForbidden();
    panelsGet($this->admin, '/supplier/sub-orders', panelsAdminSession())->assertForbidden();
});

it('shows the supplier sub-order detail and returns 404 for another supplier id', function (): void {
    panelsGet($this->supplierA, '/supplier/sub-orders/'.$this->subA->id, panelsSupplierSession())
        ->assertOk()
        ->assertSee($this->productA->sku)
        ->assertDontSee($this->productB->sku)
        ->assertSee($this->buyer->name)
        ->assertSee($this->buyer->mobile)
        ->assertSee('/supplier/sub-orders/'.$this->subA->id.'/confirm')
        ->assertDontSee('/supplier/sub-orders/'.$this->subA->id.'/ship');

    panelsGet($this->supplierA, '/supplier/sub-orders/'.$this->subB->id, panelsSupplierSession())
        ->assertNotFound();

    panelsGet($this->buyer, '/supplier/sub-orders/'.$this->subA->id, panelsBuyerSession())
        ->assertForbidden();
});

it('confirms and ships with required waybill and refuses forbidden supplier endpoints', function (): void {
    panelsPost($this->buyer, '/supplier/sub-orders/'.$this->subA->id.'/confirm', panelsBuyerSession())
        ->assertForbidden();
    panelsPost($this->admin, '/supplier/sub-orders/'.$this->subA->id.'/confirm', panelsAdminSession())
        ->assertForbidden();
    panelsPost($this->supplierB, '/supplier/sub-orders/'.$this->subA->id.'/confirm', panelsSupplierSession())
        ->assertNotFound();

    panelsPost($this->supplierA, '/supplier/sub-orders/'.$this->subA->id.'/confirm', panelsSupplierSession())
        ->assertRedirect();
    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_CONFIRMED);

    panelsGet($this->supplierA, '/supplier/sub-orders/'.$this->subA->id, panelsSupplierSession())
        ->assertOk()
        ->assertSee('/supplier/sub-orders/'.$this->subA->id.'/ship')
        ->assertDontSee('/supplier/sub-orders/'.$this->subA->id.'/confirm');

    panelsPost($this->supplierA, '/supplier/sub-orders/'.$this->subA->id.'/ship', panelsSupplierSession(), [])
        ->assertSessionHasErrors('waybill_number');
    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_CONFIRMED);

    panelsPost($this->supplierA, '/supplier/sub-orders/'.$this->subA->id.'/ship', panelsSupplierSession(), [
        'waybill_number' => '   ',
    ])->assertSessionHasErrors('waybill_number');

    panelsPost($this->supplierB, '/supplier/sub-orders/'.$this->subA->id.'/ship', panelsSupplierSession(), [
        'waybill_number' => 'WB-FOREIGN',
    ])->assertNotFound();

    panelsPost($this->supplierA, '/supplier/sub-orders/'.$this->subA->id.'/ship', panelsSupplierSession(), [
        'waybill_number' => 'WB-SUPPLIER-1',
    ])->assertRedirect();

    expect($this->subA->fresh()->status)->toBe(SubOrder::STATUS_SHIPPED)
        ->and($this->subA->fresh()->waybill_number)->toBe('WB-SUPPLIER-1');

    panelsGet($this->supplierA, '/supplier/sub-orders/'.$this->subA->id, panelsSupplierSession())
        ->assertOk()
        ->assertSee('WB-SUPPLIER-1')
        ->assertDontSee('/supplier/sub-orders/'.$this->subA->id.'/confirm')
        ->assertDontSee('/supplier/sub-orders/'.$this->subA->id.'/ship');
});
