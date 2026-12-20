<?php

declare(strict_types=1);

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Week 2 of the MVP scope: prices are edited per level and every edit is audited
 * (پیوست ۱ بند ۱۰). The audit row must name the level and the amount it had before, which is the
 * only way an admin can answer «چه کسی قیمت همکار را عوض کرد؟» after the fact.
 *
 * The tests drive the supplier form (the real write path), not the service, so a change that
 * bypasses the audit in a controller is caught here.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier('09121230101');
});

function priceAuditLevels(): array
{
    $row = DB::table('adm_audit_logs')
        ->where('event', 'pricing.price.changed')
        ->orderByDesc('id')
        ->first();

    expect($row)->not->toBeNull('هیچ ردیف حسابرسی برای تغییر قیمت نوشته نشد.');

    return json_decode((string) $row->changes, true, 512, JSON_THROW_ON_ERROR)['levels'];
}

/**
 * @param  array<string, array{amount: int, discount_percent?: int}>  $prices
 */
function supplierPricePayload(Product $product, array $prices): array
{
    return [
        'category_id' => $product->category_id,
        'sku' => $product->sku,
        'name' => $product->name,
        'status' => $product->status,
        'prices' => $prices,
    ];
}

it('audits each edited level with the previous and the new amount', function (): void {
    $product = catalogProduct($this->supplier, prices: [
        'consumer' => ['amount' => 1_000_000],
        'store' => ['amount' => 900_000],
    ]);

    $auditsBefore = DB::table('adm_audit_logs')->where('event', 'pricing.price.changed')->count();

    $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$product->id, supplierPricePayload($product, [
            'consumer' => ['amount' => 1_250_000],
            'store' => ['amount' => 900_000],
        ]))
        ->assertRedirect();

    expect(DB::table('adm_audit_logs')->where('event', 'pricing.price.changed')->count())
        ->toBe($auditsBefore + 1);

    $levels = priceAuditLevels();

    // Only the level that actually changed appears — the untouched store price is not noise.
    expect($levels)->toHaveCount(1)
        ->and($levels[0]['level'])->toBe('consumer')
        ->and($levels[0]['from'])->toBe(1_000_000)
        ->and($levels[0]['to'])->toBe(1_250_000);

    $audit = DB::table('adm_audit_logs')->where('event', 'pricing.price.changed')->orderByDesc('id')->first();

    expect((int) $audit->actor_id)->toBe($this->supplier->id)
        ->and($audit->actor_role)->toBe(RoleCode::Supplier->value)
        ->and($audit->subject_type)->toBe((new Product)->getMorphClass())
        ->and((int) $audit->subject_id)->toBe($product->id);
});

it('writes no audit row when a save changes no price', function (): void {
    $product = catalogProduct($this->supplier, prices: ['consumer' => ['amount' => 1_000_000]]);

    $auditsBefore = DB::table('adm_audit_logs')->where('event', 'pricing.price.changed')->count();

    $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$product->id, supplierPricePayload($product, [
            'consumer' => ['amount' => 1_000_000],
        ]))
        ->assertRedirect();

    expect(DB::table('adm_audit_logs')->where('event', 'pricing.price.changed')->count())
        ->toBe($auditsBefore);
});

it('records a level removed from the price list as an explicit removal', function (): void {
    $product = catalogProduct($this->supplier, prices: [
        'consumer' => ['amount' => 1_000_000],
        'store' => ['amount' => 850_000],
    ]);

    $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$product->id, supplierPricePayload($product, [
            'consumer' => ['amount' => 1_000_000],
        ]))
        ->assertRedirect();

    $levels = priceAuditLevels();

    expect($levels)->toHaveCount(1)
        ->and($levels[0]['level'])->toBe('store')
        ->and($levels[0]['from'])->toBe(850_000)
        ->and($levels[0]['to'])->toBeNull();

    expect(DB::table('pri_product_prices')->where('product_id', $product->id)->count())->toBe(1);
});

it('ignores empty optional price tiers instead of failing on blank form rows', function (): void {
    $product = catalogProduct($this->supplier, prices: [
        'consumer' => ['amount' => 1_000_000],
        'store' => ['amount' => 850_000],
    ]);

    $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$product->id, supplierPricePayload($product, [
            'consumer' => ['amount' => 1_000_000],
            'store' => ['amount' => null, 'discount_percent' => null],
            'marketer' => ['amount' => '', 'discount_percent' => ''],
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    // The cleared optional level is treated as not set: its old row is removed, no zero row
    // is written, and the default level stays intact.
    expect(DB::table('pri_product_prices')->where('product_id', $product->id)->count())->toBe(1)
        ->and(DB::table('pri_product_prices')->where('product_id', $product->id)->value('role_code'))->toBe('consumer')
        ->and((int) DB::table('pri_product_prices')->where('product_id', $product->id)->value('amount'))->toBe(1_000_000);

    $levels = priceAuditLevels();
    expect($levels)->toHaveCount(1)
        ->and($levels[0]['level'])->toBe('store')
        ->and($levels[0]['to'])->toBeNull();
});

it('rejects a non-numeric optional price with a Persian validation error rather than a 500', function (): void {
    $product = catalogProduct($this->supplier, prices: ['consumer' => ['amount' => 1_000_000]]);

    $response = $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->patch('/supplier/products/'.$product->id, supplierPricePayload($product, [
            'consumer' => ['amount' => 1_000_000],
            'store' => ['amount' => 'abc'],
        ]));

    $response->assertRedirect()->assertSessionHasErrors('prices.store.amount');

    expect(session('errors')->first('prices.store.amount'))->toContain('مبلغ قیمت');
    expect(DB::table('pri_product_prices')->where('product_id', $product->id)->count())->toBe(1);
});
