<?php

declare(strict_types=1);

use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = catalogSupplier('09121230061');
    $this->category = catalogCategory('stock-cat', null, 'انبار');
    $this->product = catalogProduct($this->supplier, ['name' => 'کالای انبار'], ['consumer' => ['amount' => 50_000]], 0, $this->category);

    $this->stock = app(StockService::class);
});

it('sets an absolute balance once and records one movement', function (): void {
    $this->stock->setOnHand($this->product->id, null, 10, StockMovement::REASON_RESTOCK);

    expect(StockItem::query()->where('product_id', $this->product->id)->value('on_hand'))->toBe(10)
        ->and(StockMovement::query()->where('product_id', $this->product->id)->count())->toBe(1);

    // Re-running with the same target is a no-op: no second movement row.
    $this->stock->setOnHand($this->product->id, null, 10, StockMovement::REASON_RESTOCK);

    expect(StockMovement::query()->where('product_id', $this->product->id)->count())->toBe(1);
});

it('applies a delta and keeps the movement log', function (): void {
    $this->stock->setOnHand($this->product->id, null, 10);
    $this->stock->adjust($this->product->id, null, -3, StockMovement::REASON_CORRECTION, note: 'شکستگی');

    $movements = StockMovement::query()->where('product_id', $this->product->id)->orderBy('id')->get();

    expect($movements)->toHaveCount(2)
        ->and($movements->last()->delta)->toBe(-3)
        ->and($movements->last()->on_hand_after)->toBe(7)
        ->and($movements->last()->note)->toBe('شکستگی');
});

it('refuses to drive the balance negative', function (): void {
    $this->stock->setOnHand($this->product->id, null, 2);

    expect(fn () => $this->stock->adjust($this->product->id, null, -5, StockMovement::REASON_SALE))
        ->toThrow(DomainException::class);

    expect((int) StockItem::query()->where('product_id', $this->product->id)->value('on_hand'))->toBe(2);
});

it('computes available as on hand minus reserved', function (): void {
    $this->stock->setOnHand($this->product->id, null, 5);

    DB::table('stk_stock_items')->where('product_id', $this->product->id)->update(['reserved' => 2]);

    expect($this->stock->availableFor($this->product->id))->toBe(3);
});

it('tracks stock per variant independently of the product-level balance', function (): void {
    $variant = ProductVariant::query()->create([
        'product_id' => $this->product->id,
        'sku' => 'VAR-1',
        'title' => 'سایز بزرگ',
        'is_active' => true,
    ]);

    $this->stock->setOnHand($this->product->id, null, 4);
    $this->stock->setOnHand($this->product->id, $variant->id, 6);

    expect(StockItem::query()->where('product_id', $this->product->id)->count())->toBe(2)
        ->and($this->stock->availableFor($this->product->id))->toBe(10);
});

it('uses the unsigned column as a second line of defence', function (): void {
    $this->stock->setOnHand($this->product->id, null, 1);
    $item = StockItem::query()->where('product_id', $this->product->id)->firstOrFail();

    expect(fn () => DB::table('stk_stock_items')->where('id', $item->id)->update(['on_hand' => -1]))
        ->toThrow(QueryException::class);
});
