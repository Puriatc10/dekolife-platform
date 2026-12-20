<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * REQ-STK-002 acceptance 2 and the supplier panel's ownership rule: a supplier reaches only its
 * own products, and another supplier's id answers 404 (not 403 — 403 would confirm the id).
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->owner = catalogSupplier('09121230021', 'تأمین‌کنندهٔ اول');
    $this->other = catalogSupplier('09121230022', 'تأمین‌کنندهٔ دوم');

    $this->category = catalogCategory('tools', null, 'ابزار');
    $this->product = catalogProduct(
        $this->owner,
        ['name' => 'محصول تأمین‌کنندهٔ اول'],
        ['consumer' => ['amount' => 500_000]],
        4,
        $this->category,
    );

    $this->foreignProduct = catalogProduct(
        $this->other,
        ['name' => 'محصول تأمین‌کنندهٔ دوم'],
        ['consumer' => ['amount' => 700_000]],
        2,
        $this->category,
    );
});

/** @return array<string, mixed> */
function supplierProductPayload(Product $product): array
{
    return [
        'category_id' => $product->category_id,
        'brand_id' => null,
        'sku' => $product->sku,
        'name' => $product->name,
        'status' => Product::STATUS_PUBLISHED,
        'prices' => ['consumer' => ['amount' => 500_000]],
        'stock' => 4,
    ];
}

function asSupplier(User $supplier): User
{
    test()->actingAs($supplier)->withSession(['active_role_code' => RoleCode::Supplier->value]);

    return $supplier;
}

it('lists only the supplier own products', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->get('/supplier/products')
        ->assertOk()
        ->assertSee('محصول تأمین‌کنندهٔ اول')
        ->assertDontSee('محصول تأمین‌کنندهٔ دوم');
});

it('refuses to open another supplier product for editing', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->get('/supplier/products/'.$this->foreignProduct->id.'/edit')
        ->assertNotFound();
});

it('refuses to update another supplier product', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$this->foreignProduct->id, supplierProductPayload($this->foreignProduct))
        ->assertNotFound();

    expect($this->foreignProduct->fresh()->name)->toBe('محصول تأمین‌کنندهٔ دوم');
});

it('refuses to archive another supplier product', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->delete('/supplier/products/'.$this->foreignProduct->id)
        ->assertNotFound();

    expect($this->foreignProduct->fresh()->status)->toBe(Product::STATUS_PUBLISHED);
});

it('refuses to change stock on another supplier product', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->post('/supplier/products/'.$this->foreignProduct->id.'/stock', [
            'on_hand' => 99,
            'reason' => 'correction',
        ])
        ->assertNotFound();

    expect($this->foreignProduct->fresh()->status)->toBe(Product::STATUS_PUBLISHED);
});

it('lets the owner edit and restock its own product', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$this->product->id, array_merge(
            supplierProductPayload($this->product),
            ['name' => 'نام ویرایش‌شده', 'short_description' => 'توضیح کوتاه'],
        ))
        ->assertRedirect();

    expect($this->product->fresh()->name)->toBe('نام ویرایش‌شده');

    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->post('/supplier/products/'.$this->product->id.'/stock', [
            'on_hand' => 12,
            'reason' => 'restock',
            'note' => 'ورود محموله',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('stk_stock_items', ['product_id' => $this->product->id, 'on_hand' => 12]);
    $this->assertDatabaseHas('stk_stock_movements', [
        'product_id' => $this->product->id,
        'reason_code' => 'restock',
        'on_hand_after' => 12,
    ]);
});

it('rejects an invalid stock value with a Persian error and refuses a correction below reserved without a 500', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->post('/supplier/products/'.$this->product->id.'/stock', [
            'on_hand' => 'abc',
            'reason' => 'correction',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('on_hand');

    expect(session('errors')->first('on_hand'))->toContain('موجودی انبار');

    DB::table('stk_stock_items')->where('product_id', $this->product->id)->update(['reserved' => 3]);

    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->post('/supplier/products/'.$this->product->id.'/stock', [
            'on_hand' => 1,
            'reason' => 'correction',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('on_hand');

    expect((int) DB::table('stk_stock_items')->where('product_id', $this->product->id)->value('on_hand'))->toBe(4);
});

it('ignores a blank stock field on the product form instead of zeroing the balance', function (): void {
    $this->actingAs($this->owner)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$this->product->id, array_merge(
            supplierProductPayload($this->product),
            ['stock' => ''],
        ))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect((int) DB::table('stk_stock_items')->where('product_id', $this->product->id)->value('on_hand'))->toBe(4);
});

it('denies the supplier panel to a consumer session', function (): void {
    /** @var User $consumer */
    $consumer = catalogConsumer([RoleCode::Consumer], '09121230023');

    $this->actingAs($consumer)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->get('/supplier/products')
        ->assertForbidden();
});
