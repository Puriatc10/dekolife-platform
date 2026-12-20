<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Application\OrderPoints;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Merchants\Application\CommissionLedger;
use App\Modules\Merchants\Application\MerchantProfileService;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Notifications\Contracts\SmsDriver;
use App\Modules\Notifications\Infrastructure\FakeSmsDriver;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Exceptions\QuoteChangedException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Application\RequestRefund;
use App\Modules\Payments\Domain\Exceptions\PaymentConflictException;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use App\Modules\Users\Domain\Exceptions\DuplicateNationalIdException;
use App\Shared\Attribution\MarketerAttribution;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier('09121410001');
    $this->secondSupplier = commerceSupplier('09121410002');
    $this->buyer = commerceBuyer('09121410003');

    /** @var User $marketerA */
    $marketerA = catalogConsumer([RoleCode::Marketer], '09121410004', 'بازاریاب اول');
    /** @var User $marketerB */
    $marketerB = catalogConsumer([RoleCode::Marketer], '09121410005', 'بازاریاب دوم');

    $this->marketerA = $marketerA;
    $this->marketerB = $marketerB;
});

function advPay(User $buyer, Order $order, string $key): Payment
{
    $payment = paymentsStart($buyer, $order, $key);
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED);

    return $payment->fresh();
}

/** @return array<int, array{sub_order_id: int, seller_user_id: int, total_amount: int}> */
function advSubOrderPayload(Order $order): array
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

// ---------------------------------------------------------------------------
// 1. Commission math
// ---------------------------------------------------------------------------

it('rounds commission per sub-order half-up even when sum differs from whole-order', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $p1 = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_010]]);
    $p2 = commerceProduct($this->secondSupplier, stock: 10, prices: ['consumer' => ['amount' => 1_010]]);

    commerceAddToCart($this->buyer, $p1, 1);
    $quote = commerceAddToCart($this->buyer, $p2, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-comm-rounding');

    advPay($this->buyer, $order, 'pay-adv-rounding');

    $commissions = Commission::query()->where('order_id', $order->getKey())->orderBy('id')->get();

    // Each 1,010 Toman sub-order at 5% = 50.5 -> half-up 51 each (sum 102 vs whole-order 2,020 * 5% = 101).
    expect($commissions)->toHaveCount(2)
        ->and((int) $commissions[0]->amount)->toBe(51)
        ->and((int) $commissions[1]->amount)->toBe(51)
        ->and((int) $commissions->sum('amount'))->toBe(102);
});

it('calculates commission on the discounted sub-order total rather than undiscounted subtotal', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    // Seed 200 points so buyer receives 5% tier discount (1,000,000 -> 950,000).
    commercePoints()->award($this->buyer, 200, 'seed', 'seed:adv:discounted');

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-comm-discounted');

    expect((int) $order->items_subtotal_amount)->toBe(1_000_000)
        ->and((int) $order->loyalty_discount_amount)->toBe(50_000)
        ->and((int) $order->grand_total_amount)->toBe(950_000);

    advPay($this->buyer, $order, 'pay-adv-discounted');

    $commission = Commission::query()->where('order_id', $order->getKey())->sole();
    expect((int) $commission->amount)->toBe(47_500); // 5% of 950,000, NOT 50,000
});

it('handles zero, tiny, and negative commission totals safely', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 100_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-comm-tiny');
    $sub = $order->subOrders()->sole();

    $ledger = app(CommissionLedger::class);

    // 0-total and 9-Toman sub-order (9 * 5% = 0.45 -> rounds to 0) produce no row.
    expect($ledger->credit(new OrderPaid((int) $order->getKey(), 1, 0, now()->toIso8601String(), [
        ['sub_order_id' => (int) $sub->getKey(), 'seller_user_id' => (int) $this->supplier->getKey(), 'total_amount' => 0],
    ])))->toBe([])
        ->and($ledger->credit(new OrderPaid((int) $order->getKey(), 1, 9, now()->toIso8601String(), [
            ['sub_order_id' => (int) $sub->getKey(), 'seller_user_id' => (int) $this->supplier->getKey(), 'total_amount' => 9],
        ])))->toBe([])
        ->and($ledger->credit(new OrderPaid((int) $order->getKey(), 1, -50_000, now()->toIso8601String(), [
            ['sub_order_id' => (int) $sub->getKey(), 'seller_user_id' => (int) $this->supplier->getKey(), 'total_amount' => -50_000],
        ])))->toBe([])
        ->and(Commission::query()->count())->toBe(0);

    // 10 Toman at 5% = 0.5 -> half-up 1 Toman.
    $created = $ledger->credit(new OrderPaid((int) $order->getKey(), 1, 10, now()->toIso8601String(), [
        ['sub_order_id' => (int) $sub->getKey(), 'seller_user_id' => (int) $this->supplier->getKey(), 'total_amount' => 10],
    ]));

    expect($created)->toHaveCount(1)
        ->and((int) $created[0]->amount)->toBe(1);
});

it('uses the payment-time commission snapshot when config rate changes later', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-comm-snapshot');

    $payment = advPay($this->buyer, $order, 'pay-adv-snapshot');

    // Admin changes rate from 5% to 12% after payment.
    config(['merchants.commission_percent' => 12]);

    $award = Commission::query()->where('order_id', $order->getKey())->sole();
    expect((int) $award->amount)->toBe(50_000)
        ->and((int) $award->rate_basis_points)->toBe(500);

    app(RequestRefund::class)->request($payment, 1_000_000, PaymentRefund::REASON_MISMATCH);

    $reverse = Commission::query()
        ->where('order_id', $order->getKey())
        ->where('entry_type', Commission::ENTRY_REVERSE)
        ->sole();

    expect((int) $reverse->amount)->toBe(-50_000)
        ->and((int) $reverse->rate_basis_points)->toBe(500);
});

it('computes commission and points without integer overflow on huge totals', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-huge-total');
    $sub = $order->subOrders()->sole();

    // 1e17 Toman fits in 64-bit signed BIGINT, but 1e17 * 500 exceeds PHP_INT_MAX.
    $hugeTotal = 100_000_000_000_000_000;

    $event = new OrderPaid((int) $order->getKey(), 1, $hugeTotal, now()->toIso8601String(), [
        ['sub_order_id' => (int) $sub->getKey(), 'seller_user_id' => (int) $this->supplier->getKey(), 'total_amount' => $hugeTotal],
    ]);

    $pointEntry = app(OrderPoints::class)->credit($event);
    $commissions = app(CommissionLedger::class)->credit($event);

    expect($pointEntry)->not->toBeNull()
        ->and((int) $pointEntry->points)->toBe(10_000_000_000_000)
        ->and($commissions)->toHaveCount(1)
        ->and((int) $commissions[0]->amount)->toBe(5_000_000_000_000_000);
});

// ---------------------------------------------------------------------------
// 2. Points math
// ---------------------------------------------------------------------------

it('floors points accrual and ignores zero or negative paid amounts', function (): void {
    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 10_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-pts-floor');
    $points = app(OrderPoints::class);

    expect($points->credit(new OrderPaid((int) $order->getKey(), 1, 9_999, now()->toIso8601String(), [])))->toBeNull()
        ->and($points->credit(new OrderPaid((int) $order->getKey(), 1, 0, now()->toIso8601String(), [])))->toBeNull()
        ->and($points->credit(new OrderPaid((int) $order->getKey(), 1, -20_000, now()->toIso8601String(), [])))->toBeNull();

    $entry = $points->credit(new OrderPaid((int) $order->getKey(), 1, 19_999, now()->toIso8601String(), []));
    expect($entry)->not->toBeNull()
        ->and((int) $entry->points)->toBe(1);
});

it('prevents a second payment attempt from re-crediting or double-reversing after a refund', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 2);
    $order = commercePlace($this->buyer, $quote, 'adv-paid-refund-second-pay');

    $first = paymentsStart($this->buyer, $order, 'pay-first');
    $second = paymentsStart($this->buyer, $order, 'pay-second');

    fakeGatewayCapture($first);
    expect(paymentsCallback(['reference' => $first->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED);

    // Refund the applied capture.
    app(RequestRefund::class)->request($first->fresh(), 2_000_000, PaymentRefund::REASON_MISMATCH);

    // A pre-initiated second payment captures and arrives later -> treated as late capture, no reward/double-reverse.
    fakeGatewayCapture($second);
    expect(paymentsCallback(['reference' => $second->reference])->result)->toBe(PaymentCallback::RESULT_LATE_CAPTURE);

    // Starting a brand new payment after paid+refunded is also refused.
    expect(fn () => paymentsStart($this->buyer, $order->fresh(), 'pay-third'))
        ->toThrow(PaymentConflictException::class);

    expect(commercePoints()->balanceFor($this->buyer))->toBe(0)
        ->and(PointEntry::query()->where('user_id', $this->buyer->getKey())->count())->toBe(2)
        ->and(Commission::query()->where('order_id', $order->getKey())->count())->toBe(2)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);
});

// ---------------------------------------------------------------------------
// 3. Attribution
// ---------------------------------------------------------------------------

it('keeps the buyer registration referrer even after visiting another marketer link', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $codeB = app(MarketerAttribution::class)->codeFor($this->marketerB);
    $this->actingAs($this->buyer)->get('/r/'.$codeB);

    // Profile update cannot inject referred_by_marketer_id either.
    $this->actingAs($this->buyer)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->post('/account/profile', [
            'name' => $this->buyer->name,
            'referred_by_marketer_id' => $this->marketerB->getKey(),
        ]);

    expect((int) $this->buyer->fresh()->referred_by_marketer_id)->toBe((int) $this->marketerA->getKey());

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-buyer-change-ref');
    advPay($this->buyer, $order, 'pay-adv-buyer-ref');

    $commission = Commission::query()->where('order_id', $order->getKey())->sole();
    expect((int) $commission->marketer_user_id)->toBe((int) $this->marketerA->getKey());
});

it('does not allow a second marketer to hijack a supplier store via a second or rejected profile', function (): void {
    $profiles = app(MerchantProfileService::class);
    $admin = User::factory()->create();
    $admin->assignRole(RoleCode::Admin);

    // Supplier's real supplier profile was approved with marketer A.
    $supplierProfile = $profiles->submit($this->supplier, 'supplier', [
        'business_name' => 'تأمین‌کننده اصلی',
        'national_id' => '0499370899',
    ], $this->marketerA);
    $profiles->approve($supplierProfile, $admin);

    // Second marketer gets a pending (or rejected) store profile submitted on the same seller account.
    $storeProfile = $profiles->submit($this->supplier, 'store', [
        'business_name' => 'فروشگاه دوم',
        'national_id' => '0499370899',
    ], $this->marketerB);
    expect($storeProfile->status)->toBe(MerchantProfile::STATUS_PENDING);

    // A second user trying to reuse the same national_id under marketer B is also refused.
    $cloneUser = commerceBuyer('09121410099');
    expect(fn () => $profiles->submit($cloneUser, 'store', [
        'business_name' => 'کپی فروشگاه',
        'national_id' => '0499370899',
    ], $this->marketerB))->toThrow(DuplicateNationalIdException::class);

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-store-reregister');
    advPay($this->buyer, $order, 'pay-adv-store-reregister');

    $commission = Commission::query()->where('order_id', $order->getKey())->sole();
    expect((int) $commission->marketer_user_id)->toBe((int) $this->marketerA->getKey());

    // A rejected supplier profile never earns commission either.
    $rejectedSupplier = commerceSupplier('09121410098');
    $rejectedProfile = $profiles->submit($rejectedSupplier, 'supplier', [
        'business_name' => 'تأمین‌کننده ردشده',
        'national_id' => '0084575948',
    ], $this->marketerB);
    $profiles->reject($rejectedProfile, $admin, 'مدارک ناقص');

    $pRejected = commerceProduct($rejectedSupplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $qRejected = commerceAddToCart($this->buyer, $pRejected, 1);
    $oRejected = commercePlace($this->buyer, $qRejected, 'adv-rejected-profile');
    advPay($this->buyer, $oRejected, 'pay-adv-rejected-profile');
    expect(Commission::query()->where('order_id', $oRejected->getKey())->count())->toBe(0);
});

it('does not attribute commissions to a deactivated or demoted marketer, while still reversing past awards', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 20, prices: ['consumer' => ['amount' => 1_000_000]]);

    // Order 1 while marketer A is active -> awarded.
    $q1 = commerceAddToCart($this->buyer, $product, 1);
    $o1 = commercePlace($this->buyer, $q1, 'adv-marketer-active-1');
    $p1 = advPay($this->buyer, $o1, 'pay-adv-marketer-active-1');
    expect(Commission::query()->where('order_id', $o1->getKey())->count())->toBe(1);

    // Deactivate marketer A -> referral link ignored and new order earns 0 commission.
    $this->marketerA->forceFill(['is_active' => false])->save();
    $codeA = app(MarketerAttribution::class)->codeFor($this->marketerA);
    expect(app(MarketerAttribution::class)->find($codeA))->toBeNull();

    $q2 = commerceAddToCart($this->buyer, $product, 1);
    $o2 = commercePlace($this->buyer, $q2, 'adv-marketer-inactive-2');
    advPay($this->buyer, $o2, 'pay-adv-marketer-inactive-2');
    expect(Commission::query()->where('order_id', $o2->getKey())->count())->toBe(0);

    // Reactivate marketer A, then revoke Marketer role (level changed) -> still earns 0 new commission.
    $this->marketerA->forceFill(['is_active' => true])->save();
    $this->marketerA->revokeRole(RoleCode::Marketer);

    $q3 = commerceAddToCart($this->buyer, $product, 1);
    $o3 = commercePlace($this->buyer, $q3, 'adv-marketer-demoted-3');
    advPay($this->buyer, $o3, 'pay-adv-marketer-demoted-3');
    expect(Commission::query()->where('order_id', $o3->getKey())->count())->toBe(0);

    // Refunding Order 1 must still reverse the historical commission even after demotion.
    app(RequestRefund::class)->request($p1, 1_000_000, PaymentRefund::REASON_MISMATCH);
    expect((int) Commission::query()->where('order_id', $o1->getKey())->sum('amount'))->toBe(0);
});

it('blocks same-user and same-national-id self-referral across accounts', function (): void {
    // 1) Self-referral via own seller store with a second buyer account is blocked.
    $marketerSeller = catalogConsumer([RoleCode::Marketer, RoleCode::Supplier], '09121410081', 'فروشنده بازاریاب');
    $secondAccount = commerceBuyer('09121410082');
    $secondAccount->forceFill(['referred_by_marketer_id' => $marketerSeller->getKey()])->save();

    $ownProduct = commerceProduct($marketerSeller, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $q = commerceAddToCart($secondAccount, $ownProduct, 1);
    $o = commercePlace($secondAccount, $q, 'adv-self-seller-second');
    advPay($secondAccount, $o, 'pay-adv-self-seller-second');
    expect(Commission::query()->where('order_id', $o->getKey())->count())->toBe(0);

    // 2) Duplicate national ID across a marketer's own profile and second account is blocked.
    $profiles = app(MerchantProfileService::class);
    $profiles->submit($marketerSeller, 'supplier', [
        'business_name' => 'تأمین‌کننده بازاریاب',
        'national_id' => '0499370899',
    ]);
    expect(fn () => $profiles->submit($secondAccount, 'store', [
        'business_name' => 'فروشگاه دوم همان شخص',
        'national_id' => '0499370899',
    ], $marketerSeller))->toThrow(DuplicateNationalIdException::class);

    // 3) Separate consumer registration with distinct mobile & no national ID (OTP flow) carries referral.
    $sms = new FakeSmsDriver;
    $this->app->instance(SmsDriver::class, $sms);
    $codeA = app(MarketerAttribution::class)->codeFor($this->marketerA);
    $this->get('/r/'.$codeA)->assertRedirect(route('register'));
    $this->post('/register', ['mobile' => '09121410083'])->assertRedirect(route('register.verify'));
    preg_match('/(\d{6})/u', (string) $sms->lastMessageTo('09121410083'), $matches);
    $this->post('/register/verify', ['code' => $matches[1], 'name' => 'حساب دوم'])->assertRedirect(route('panel.consumer'));
    $newAccount = User::query()->where('mobile', '09121410083')->firstOrFail();
    expect((int) $newAccount->referred_by_marketer_id)->toBe((int) $this->marketerA->getKey());

    // Without consumer national-ID KYC in MVP, a distinct-mobile consumer buying from an unrelated supplier earns commission.
    $thirdPartyProduct = commerceProduct($this->supplier, stock: 5, prices: ['consumer' => ['amount' => 1_000_000]]);
    $qDistinct = commerceAddToCart($newAccount, $thirdPartyProduct, 1);
    $oDistinct = commercePlace($newAccount, $qDistinct, 'adv-distinct-sim');
    advPay($newAccount, $oDistinct, 'pay-adv-distinct-sim');
    expect(Commission::query()->where('order_id', $oDistinct->getKey())->count())->toBe(1);
});

// ---------------------------------------------------------------------------
// 4. Reversal
// ---------------------------------------------------------------------------

it('reverses points and commission proportionally on a partial refund', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 2);
    $order = commercePlace($this->buyer, $quote, 'adv-partial-refund');

    $payment = advPay($this->buyer, $order, 'pay-adv-partial-refund');

    // Refund 25% of the paid order (500,000 of 2,000,000).
    app(RequestRefund::class)->request($payment, 500_000, PaymentRefund::REASON_MISMATCH);

    expect(commercePoints()->balanceFor($this->buyer))->toBe(150) // 200 - 50
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(75_000); // 100,000 - 25,000
});

it('does not leave unreversed rewards when refund arrives before OrderPaid listeners run', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 2);
    $order = commercePlace($this->buyer, $quote, 'adv-refund-before-credit');

    // Capture the payment while OrderPaid listeners are delayed (not yet executed).
    Event::fake([OrderPaid::class]);
    $payment = advPay($this->buyer, $order, 'pay-adv-refund-before-credit');
    expect(PointEntry::query()->count())->toBe(0)
        ->and(Commission::query()->count())->toBe(0);

    // Refund arrives BEFORE commission/points rows exist.
    app(RequestRefund::class)->request($payment, 2_000_000, PaymentRefund::REASON_MISMATCH);

    // Now the delayed OrderPaid listeners run.
    $event = new OrderPaid(
        (int) $order->getKey(),
        (int) $payment->getKey(),
        2_000_000,
        now()->toIso8601String(),
        advSubOrderPayload($order),
    );
    app(OrderPoints::class)->credit($event);
    app(CommissionLedger::class)->credit($event);

    expect(commercePoints()->balanceFor($this->buyer))->toBe(0)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);

    // Subsequent tier quote must NOT get a discount from the refunded order's points.
    $nextQuote = commerceAddToCart($this->buyer, $product, 1);
    expect($nextQuote['loyalty_basis_points'])->toBe(0)
        ->and($nextQuote['discount_amount'])->toBe(0);

    // Partial refund arriving before OrderPaid listeners still yields exact net partial rewards.
    commerceCart()->clear($this->buyer);
    $qPartial = commerceAddToCart($this->buyer, $product, 2);
    $oPartial = commercePlace($this->buyer, $qPartial, 'adv-partial-before-credit');
    $pPartial = advPay($this->buyer, $oPartial, 'pay-adv-partial-before-credit');

    app(RequestRefund::class)->request($pPartial, 500_000, PaymentRefund::REASON_MISMATCH);

    $partialEvent = new OrderPaid(
        (int) $oPartial->getKey(),
        (int) $pPartial->getKey(),
        2_000_000,
        now()->toIso8601String(),
        advSubOrderPayload($oPartial),
    );
    app(OrderPoints::class)->credit($partialEvent);
    app(CommissionLedger::class)->credit($partialEvent);

    expect(commercePoints()->balanceFor($this->buyer))->toBe(150)
        ->and((int) Commission::query()->where('order_id', $oPartial->getKey())->sum('amount'))->toBe(75_000);
});

it('rejects marking a commission row as paid or settled at the database constraint level', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $quote = commerceAddToCart($this->buyer, $product, 1);
    $order = commercePlace($this->buyer, $quote, 'adv-settled-status');
    advPay($this->buyer, $order, 'pay-adv-settled-status');

    $commission = Commission::query()->where('order_id', $order->getKey())->sole();

    expect(fn () => DB::table('mer_commissions')
        ->where('id', $commission->getKey())
        ->update(['status' => 'paid']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('mer_commissions')
            ->where('id', $commission->getKey())
            ->update(['status' => 'settled']))->toThrow(QueryException::class);
});

// ---------------------------------------------------------------------------
// 5. Tier discount
// ---------------------------------------------------------------------------

it('rejects checkout with stale quote when points arrive between quote and checkout', function (): void {
    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $staleQuote = commerceAddToCart($this->buyer, $product, 1);
    expect($staleQuote['loyalty_basis_points'])->toBe(0)
        ->and($staleQuote['total_amount'])->toBe(1_000_000);

    // Points arrive after buyer received quote, before checkout is submitted.
    commercePoints()->award($this->buyer, 200, 'order_paid', 'order:99999:points:award');

    expect(fn () => commercePlace($this->buyer, $staleQuote, 'adv-tier-race'))
        ->toThrow(QuoteChangedException::class);

    expect(Order::query()->where('buyer_user_id', $this->buyer->getKey())->count())->toBe(0);
});

it('never computes tier discount from points that were later reversed', function (): void {
    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $q1 = commerceAddToCart($this->buyer, $product, 2);
    $o1 = commercePlace($this->buyer, $q1, 'adv-tier-rev-1');
    $p1 = advPay($this->buyer, $o1, 'pay-adv-tier-rev-1');

    expect(commercePoints()->balanceFor($this->buyer))->toBe(200);

    app(RequestRefund::class)->request($p1, 2_000_000, PaymentRefund::REASON_MISMATCH);
    expect(commercePoints()->balanceFor($this->buyer))->toBe(0);

    $q2 = commerceAddToCart($this->buyer, $product, 1);
    expect($q2['loyalty_basis_points'])->toBe(0)
        ->and($q2['discount_amount'])->toBe(0)
        ->and($q2['total_amount'])->toBe(1_000_000);
});

// ---------------------------------------------------------------------------
// 6. Authorization
// ---------------------------------------------------------------------------

it('isolates commissions and points across marketers, suppliers, and admin actions', function (): void {
    $this->buyer->forceFill(['referred_by_marketer_id' => $this->marketerA->getKey()])->save();

    $product = commerceProduct($this->supplier, stock: 10, prices: ['consumer' => ['amount' => 1_000_000]]);
    $q1 = commerceAddToCart($this->buyer, $product, 1);
    $o1 = commercePlace($this->buyer, $q1, 'adv-auth-1');
    advPay($this->buyer, $o1, 'pay-adv-auth-1');

    $commissionA = Commission::query()->where('order_id', $o1->getKey())->sole();

    // Marketer B cannot view Marketer A's commission (404), and cannot read buyer's points via query param.
    $this->actingAs($this->marketerB)
        ->withSession(['active_role_code' => RoleCode::Marketer->value])
        ->get('/marketer/commissions/'.$commissionA->getKey())
        ->assertNotFound();

    $this->get('/marketer/commissions/not-an-id')->assertNotFound();

    Sanctum::actingAs($this->marketerB, ['identity:read']);
    $this->getJson('/api/v1/points?user_id='.$this->buyer->getKey())
        ->assertOk()
        ->assertJsonPath('data.balance', 0)
        ->assertJsonCount(0, 'data.entries');

    // Supplier cannot access marketer commission endpoints (403), even if dual-role with supplier active.
    $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->get('/marketer/commissions')
        ->assertForbidden();

    $this->actingAs($this->supplier)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->get('/marketer/commissions/'.$commissionA->getKey())
        ->assertForbidden();

    $dualRole = catalogConsumer([RoleCode::Supplier, RoleCode::Marketer], '09121410077', 'دو نقشه');
    $this->actingAs($dualRole)
        ->withSession(['active_role_code' => RoleCode::Supplier->value])
        ->get('/marketer/commissions')
        ->assertForbidden();

    Sanctum::actingAs($this->supplier, ['identity:read']);
    $this->getJson('/api/v1/points?user_id='.$this->buyer->getKey())
        ->assertOk()
        ->assertJsonPath('data.balance', 0);

    // Normal users cannot call admin routes or override loyalty/commission rates via checkout/payment tampering.
    $freshBuyer = commerceBuyer('09121410078');
    $this->actingAs($freshBuyer)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->get('/admin')
        ->assertForbidden();

    Sanctum::actingAs($freshBuyer, ['identity:read']);
    $q2 = commerceAddToCart($freshBuyer, $product, 1);
    $res = $this->postJson('/api/v1/checkout', array_merge([
        'idempotency_key' => 'adv-auth-tamper',
        'quote_hash' => $q2['quote_hash'],
        'loyalty_basis_points' => 500,
        'discount_amount' => 500_000,
        'commission_percent' => 50,
        'toman_per_point' => 1,
    ], commerceDeliveryAddress()))->assertCreated();

    expect((int) $res->json('data.loyalty_discount_amount'))->toBe(0)
        ->and((int) $res->json('data.grand_total_amount'))->toBe(1_000_000);
});
