<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Merchants\Application\MerchantProfileService;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Orders\Application\ExpireUnpaidOrders;
use App\Modules\Orders\Application\OrderRewardsReversal;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Application\RequestRefund;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/*
 * Week 4: a paid order credits simple amount-based points to the buyer and one pending
 * commission per attributed supplier sub-order, each exactly once; a refund reverses both once
 * as separate postings. Late capture and mismatch never had a paid order, so they post nothing.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier('09121350001');
    $this->buyer = commerceBuyer('09121350002');
    $this->product = commerceProduct($this->supplier, stock: 20);

    /** @var User $marketer */
    $marketer = catalogConsumer([RoleCode::Marketer], '09121350003', 'بازاریاب هفتهٔ چهارم');
    $this->marketer = $marketer;
});

function rewardsMarketer(): User
{
    /** @var User $marketer */
    $marketer = catalogConsumer([RoleCode::Marketer], '09121350009', 'بازاریاب فروشگاه');

    return $marketer;
}

function rewardsPay(User $buyer, Order $order, string $key = 'pay-rewards'): Payment
{
    $payment = paymentsStart($buyer, $order, $key);
    fakeGatewayCapture($payment);

    $outcome = paymentsCallback(['reference' => $payment->reference]);
    expect($outcome->result)->toBe(PaymentCallback::RESULT_APPLIED);

    return $payment->fresh();
}

/** @return array<int, array{sub_order_id: int, seller_user_id: int, total_amount: int}> */
function rewardsSubOrderPayload(Order $order): array
{
    return SubOrder::query()
        ->where('order_id', $order->getKey())
        ->orderBy('id')
        ->get()
        ->map(static fn (SubOrder $sub): array => [
            'sub_order_id' => (int) $sub->getKey(),
            'seller_user_id' => (int) $sub->seller_user_id,
            'total_amount' => (int) $sub->total_amount,
        ])
        ->all();
}

it('credits points and one pending commission once when OrderPaid is delivered twice', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketer->getKey()])->save();

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'order-rewards-duplicate');

    $payment = rewardsPay($this->buyer, $order);
    $payload = rewardsSubOrderPayload($order);

    $event = new OrderPaid(
        (int) $order->getKey(),
        (int) $payment->getKey(),
        2_000_000,
        now()->toIso8601String(),
        $payload,
    );

    event($event);
    event($event);

    $awards = PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:award')->get();
    $commissions = Commission::query()->where('order_id', $order->getKey())->get();

    expect($awards)->toHaveCount(1)
        ->and((int) $awards->sole()->points)->toBe(200) // 2,000,000 / 10,000
        ->and((int) $awards->sole()->user_id)->toBe((int) $this->buyer->getKey())
        ->and($commissions)->toHaveCount(1)
        ->and((int) $commissions->sole()->amount)->toBe(100_000) // 5 % of the sub-order total
        ->and((int) $commissions->sole()->marketer_user_id)->toBe((int) $this->marketer->getKey())
        ->and($commissions->sole()->status)->toBe(Commission::STATUS_PENDING)
        ->and((int) $commissions->sole()->rate_basis_points)->toBe(500);
});

it('attributes the commission to the store marketer when the seller was referred', function (): void {
    $storeMarketer = rewardsMarketer();

    app(MerchantProfileService::class)->submit($this->supplier, 'supplier', [
        'business_name' => 'تأمین‌کنندهٔ منتسب',
        'national_id' => '0499370899',
    ], $storeMarketer);

    $quote = commerceAddToCart($this->buyer, $this->product, 1);
    $order = commercePlace($this->buyer, $quote, 'order-rewards-store');

    rewardsPay($this->buyer, $order, 'pay-rewards-store');

    $commission = Commission::query()->where('order_id', $order->getKey())->sole();

    expect((int) $commission->marketer_user_id)->toBe((int) $storeMarketer->getKey())
        ->and((int) $commission->amount)->toBe(50_000)
        ->and($commission->status)->toBe(Commission::STATUS_PENDING);
});

it('reverses the points and the pending commission exactly once on a refund', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketer->getKey()])->save();

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $order = commercePlace($this->buyer, $quote, 'order-rewards-reversal');

    $payment = rewardsPay($this->buyer, $order, 'pay-rewards-reversal');

    $refund = app(RequestRefund::class)
        ->request($payment, 2_000_000, PaymentRefund::REASON_MISMATCH);
    $again = app(RequestRefund::class)
        ->request($payment->fresh(), 2_000_000, PaymentRefund::REASON_MISMATCH);

    $reverse = PointEntry::query()
        ->where('reference', 'order:'.$order->getKey().':points:reverse')
        ->get();
    $reversals = Commission::query()
        ->where('order_id', $order->getKey())
        ->where('entry_type', Commission::ENTRY_REVERSE)
        ->get();

    expect($again->getKey())->toBe($refund->getKey())
        ->and($reverse)->toHaveCount(1)
        ->and((int) $reverse->sole()->points)->toBe(-200)
        ->and($reverse->sole()->entry_type)->toBe(PointEntry::TYPE_REVERSE)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe(0)
        ->and($reversals)->toHaveCount(1)
        ->and((int) $reversals->sole()->amount)->toBe(-100_000)
        ->and($reversals->sole()->status)->toBe(Commission::STATUS_REVERSED)
        // The original evidence rows are untouched: a reversal is a separate posting.
        ->and(PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:award')->count())->toBe(1)
        ->and(Commission::query()->where('order_id', $order->getKey())->where('entry_type', Commission::ENTRY_AWARD)->count())->toBe(1);

    // A direct second reversal (a cancellation retried after a crash) posts nothing new.
    app(OrderRewardsReversal::class)->reverseForOrder($order);

    expect(PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:reverse')->count())->toBe(1)
        ->and(Commission::query()->where('order_id', $order->getKey())->where('entry_type', Commission::ENTRY_REVERSE)->count())->toBe(1);
});

it('posts nothing for a late capture or a mismatched capture', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketer->getKey()])->save();

    $mismatchQuote = commerceAddToCart($this->buyer, $this->product, 1);
    $mismatchOrder = commercePlace($this->buyer, $mismatchQuote, 'order-rewards-mismatch');
    $mismatch = paymentsStart($this->buyer, $mismatchOrder, 'pay-rewards-mismatch');
    fakeGatewayCapture($mismatch, 999_999);

    expect(paymentsCallback(['reference' => $mismatch->reference])->result)
        ->toBe(PaymentCallback::RESULT_MISMATCH);

    $lateQuote = commerceAddToCart($this->buyer, $this->product, 1);
    $lateOrder = commercePlace($this->buyer, $lateQuote, 'order-rewards-late');
    $late = paymentsStart($this->buyer, $lateOrder, 'pay-rewards-late');
    $lateOrder->forceFill(['expires_at' => now()->subMinute()])->save();
    app(ExpireUnpaidOrders::class)->expire((int) $lateOrder->getKey());
    fakeGatewayCapture($late);

    expect(paymentsCallback(['reference' => $late->reference])->result)
        ->toBe(PaymentCallback::RESULT_LATE_CAPTURE)
        ->and(PointEntry::query()->count())->toBe(0)
        ->and(Commission::query()->count())->toBe(0);
});

it('pays no commission when the marketer is the buyer of the attributed order', function (): void {
    $selfMarketer = $this->marketer;
    $selfMarketer->assignRole(RoleCode::Consumer);
    $selfMarketer->forceFill(['referred_by_marketer_id' => $selfMarketer->getKey()])->save();

    $quote = commerceAddToCart($selfMarketer, $this->product, 1);
    $order = commercePlace($selfMarketer, $quote, 'order-rewards-self');

    rewardsPay($selfMarketer, $order, 'pay-rewards-self');

    expect(Commission::query()->count())->toBe(0)
        ->and((int) PointEntry::query()->where('user_id', $selfMarketer->getKey())->sum('points'))->toBe(100);
});

it('uses the credited points on the next order tier, never on the current one', function (): void {
    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $first = commercePlace($this->buyer, $quote, 'order-tier-first');

    rewardsPay($this->buyer, $first, 'pay-tier-first');

    expect((int) $first->loyalty_discount_amount)->toBe(0)
        ->and(commercePoints()->balanceFor($this->buyer))->toBe(200);

    $nextQuote = commerceAddToCart($this->buyer, $this->product, 2);
    $next = commercePlace($this->buyer, $nextQuote, 'order-tier-next');

    expect((int) $next->loyalty_discount_amount)->toBe(100_000) // 200 points → 5 %
        ->and((int) $next->grand_total_amount)->toBe(1_900_000)
        ->and((int) $first->fresh()->loyalty_discount_amount)->toBe(0);

    Sanctum::actingAs($this->buyer, ['identity:read']);

    $this->getJson('/api/v1/points')
        ->assertOk()
        ->assertJsonPath('data.balance', 200)
        ->assertJsonPath('data.entries.0.reference', 'order:'.$first->getKey().':points:award');

    $other = commerceBuyer('09121350021');
    Sanctum::actingAs($other, ['identity:read']);

    $this->getJson('/api/v1/points')
        ->assertOk()
        ->assertJsonPath('data.balance', 0)
        ->assertJsonCount(0, 'data.entries');
});
