<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Merchants\Domain\Models\Commission;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Week 4: the marketer's commission page lists only their own records. A foreign record is a
 * 404 because ownership is scoped in the query, never a 403 that confirms it exists.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier('09121360001');
    $this->buyer = commerceBuyer('09121360002');
    $this->product = commerceProduct($this->supplier, stock: 20);

    /** @var User $first */
    $first = catalogConsumer([RoleCode::Marketer], '09121360003', 'بازاریاب اول');
    /** @var User $second */
    $second = catalogConsumer([RoleCode::Marketer], '09121360004', 'بازاریاب دوم');

    $this->firstMarketer = $first;
    $this->secondMarketer = $second;
});

function commissionPageOrder(User $buyer, Product $product, string $key): array
{
    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, $key);

    return [$order, $order->subOrders()->sole()];
}

it('lists only the marketer own commissions and returns 404 for another marketer record', function (): void {
    [$firstOrder, $firstSubOrder] = commissionPageOrder($this->buyer, $this->product, 'order-commission-a');
    [$secondOrder, $secondSubOrder] = commissionPageOrder($this->buyer, $this->product, 'order-commission-b');

    $first = Commission::query()->create([
        'marketer_user_id' => $this->firstMarketer->getKey(),
        'order_id' => $firstOrder->getKey(),
        'sub_order_id' => $firstSubOrder->getKey(),
        'seller_user_id' => $this->supplier->getKey(),
        'amount' => 50_000,
        'entry_type' => Commission::ENTRY_AWARD,
        'status' => Commission::STATUS_PENDING,
        'rate_basis_points' => 500,
        'reference' => 'commission:sub_order:'.$firstSubOrder->getKey().':award',
        'reason_code' => 'order_paid',
        'created_at' => now(),
    ]);

    $second = Commission::query()->create([
        'marketer_user_id' => $this->secondMarketer->getKey(),
        'order_id' => $secondOrder->getKey(),
        'sub_order_id' => $secondSubOrder->getKey(),
        'seller_user_id' => $this->supplier->getKey(),
        'amount' => 70_000,
        'entry_type' => Commission::ENTRY_AWARD,
        'status' => Commission::STATUS_PENDING,
        'rate_basis_points' => 500,
        'reference' => 'commission:sub_order:'.$secondSubOrder->getKey().':award',
        'reason_code' => 'order_paid',
        'created_at' => now(),
    ]);

    $this->actingAs($this->firstMarketer)
        ->withSession(['active_role_code' => RoleCode::Marketer->value])
        ->get('/marketer/commissions')
        ->assertOk()
        ->assertSee('50,000')
        ->assertDontSee('70,000');

    $this->get('/marketer/commissions/'.$first->getKey())
        ->assertOk()
        ->assertSee($first->reference);

    $this->get('/marketer/commissions/'.$second->getKey())
        ->assertNotFound();
});
