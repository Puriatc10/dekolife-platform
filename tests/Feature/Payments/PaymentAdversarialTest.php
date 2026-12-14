<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Application\CheckoutService;
use App\Modules\Orders\Application\ExpireUnpaidOrders;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Application\RequestRefund;
use App\Modules\Payments\Domain\Exceptions\PaymentConflictException;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use App\Modules\Payments\Infrastructure\Gateway\GatewayNotConfiguredException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier();
    $this->buyer = commerceBuyer();
    $this->stockUnits = 10;
    $this->product = commerceProduct($this->supplier, stock: $this->stockUnits);

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $this->order = commercePlace($this->buyer, $quote, 'order-week4-adv');
});

it('refuses to start a payment for any non-payable order', function (): void {
    $expired = $this->order->fresh();
    $expired->forceFill(['expires_at' => now()->subMinute()])->save();
    expect(fn () => paymentsStart($this->buyer, $expired, 'pay-expired'))
        ->toThrow(PaymentConflictException::class);

    $zero = $this->order->fresh();
    $zero->forceFill(['expires_at' => now()->addHour(), 'grand_total_amount' => 0])->save();
    expect(fn () => paymentsStart($this->buyer, $zero, 'pay-zero'))
        ->toThrow(PaymentConflictException::class);

    $cancellable = $this->order->fresh();
    $cancellable->forceFill(['grand_total_amount' => 2_000_000])->save();
    $pending = paymentsStart($this->buyer, $cancellable, 'pay-cancel-existing');
    app(CheckoutService::class)->cancel($this->buyer, $cancellable);
    expect(fn () => paymentsStart($this->buyer, $cancellable, 'pay-cancel-new'))
        ->toThrow(PaymentConflictException::class)
        ->and(fn () => paymentsStart($this->buyer, $cancellable, 'pay-cancel-existing'))
        ->toThrow(PaymentConflictException::class);

    expect($pending->refresh()->status)->toBe(Payment::STATUS_PENDING);

    $paidQuote = commerceAddToCart($this->buyer, $this->product, 1);
    $paidOrder = commercePlace($this->buyer, $paidQuote, 'order-paid-refusal');
    $paidPayment = paymentsStart($this->buyer, $paidOrder, 'pay-paid-refusal');
    fakeGatewayCapture($paidPayment);
    expect(paymentsCallback(['reference' => $paidPayment->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED);
    expect(fn () => paymentsStart($this->buyer, $paidOrder, 'pay-paid-new'))
        ->toThrow(PaymentConflictException::class)
        ->and(fn () => paymentsStart($this->buyer, $paidOrder, 'pay-paid-refusal'))
        ->toThrow(PaymentConflictException::class);

    $otherBuyer = commerceBuyer('09121330011');
    expect(fn () => paymentsStart($otherBuyer, $this->order->fresh(), 'pay-foreign'))
        ->toThrow(NotFoundHttpException::class);
});

it('caps a second successful payment on one order at exactly one refund', function (): void {
    Event::fake([OrderPaid::class]);

    $first = paymentsStart($this->buyer, $this->order, 'pay-attempt-a');
    $second = paymentsStart($this->buyer, $this->order, 'pay-attempt-b');
    expect($first->getKey())->not->toBe($second->getKey());

    fakeGatewayCapture($first);
    fakeGatewayCapture($second);

    expect(paymentsCallback(['reference' => $first->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED)
        ->and(paymentsCallback(['reference' => $second->reference])->result)->toBe(PaymentCallback::RESULT_LATE_CAPTURE)
        ->and(paymentsCallback(['reference' => $second->reference])->result)->toBe(PaymentCallback::RESULT_DUPLICATE);

    $order = $this->order->fresh();
    expect($order->status)->toBe(Order::STATUS_PAID)
        ->and((int) $order->paid_amount)->toBe(2_000_000)
        ->and(PaymentRefund::query()->count())->toBe(1)
        ->and((int) PaymentRefund::query()->sole()->amount)->toBe(2_000_000);

    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

it('returns the same payment for a double click and retries initiation after a driver failure', function (): void {
    $first = paymentsStart($this->buyer, $this->order, 'pay-double');
    $second = paymentsStart($this->buyer, $this->order, 'pay-double');
    expect($second->getKey())->toBe($first->getKey())
        ->and(Payment::query()->where('order_id', $this->order->getKey())->count())->toBe(1);

    $quote = commerceAddToCart($this->buyer, $this->product, 1);
    $order = commercePlace($this->buyer, $quote, 'order-retry-init');

    config([
        'payments.gateway' => 'zarinpal',
        'payments.gateways.zarinpal.merchant_id' => null,
    ]);

    expect(fn () => paymentsStart($this->buyer, $order, 'pay-retry-init'))
        ->toThrow(GatewayNotConfiguredException::class);

    $stuck = Payment::query()->where('order_id', $order->getKey())->where('idempotency_key', 'pay-retry-init')->sole();
    expect($stuck->status)->toBe(Payment::STATUS_INITIATED)
        ->and($stuck->authority)->toBeNull();

    config(['payments.gateways.zarinpal.merchant_id' => 'MERCHANT-RETRY']);
    Http::fake([
        '*request.json' => Http::response(['data' => ['code' => 100, 'authority' => 'AUTH-RETRY']], 200),
    ]);

    $retried = paymentsStart($this->buyer, $order, 'pay-retry-init');
    expect($retried->status)->toBe(Payment::STATUS_PENDING)
        ->and($retried->authority)->toBe('AUTH-RETRY')
        ->and($retried->redirect_url)->toContain('AUTH-RETRY')
        ->and(Payment::query()->where('order_id', $order->getKey())->count())->toBe(1);
});

it('ignores forged order id and wrong reference in callbacks', function (): void {
    $otherQuote = commerceAddToCart($this->buyer, $this->product, 1);
    $otherOrder = commercePlace($this->buyer, $otherQuote, 'order-forged-target');

    $payment = paymentsStart($this->buyer, $this->order, 'pay-forged-order-id');
    fakeGatewayCapture($payment);

    $outcome = paymentsCallback([
        'reference' => $payment->reference,
        'order_id' => (int) $otherOrder->getKey(),
        'status' => 'success',
    ]);

    expect($outcome->result)->toBe(PaymentCallback::RESULT_APPLIED)
        ->and($otherOrder->fresh()->status)->toBe(Order::STATUS_AWAITING_PAYMENT)
        ->and((int) $otherOrder->fresh()->paid_amount)->toBe(0)
        ->and(paymentsCallback(['reference' => 'PAY-DOES-NOT-EXIST'])->result)->toBe(PaymentCallback::RESULT_UNKNOWN);
});

it('returns unknown and 200 for malformed or huge callback payloads', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-malformed');
    fakeGatewayCapture($payment);

    $this->postJson('/api/v1/payments/callback', ['reference' => ['nested']])
        ->assertOk()
        ->assertJsonPath('data.result', PaymentCallback::RESULT_UNKNOWN);

    $this->postJson('/api/v1/payments/callback', ['reference' => str_repeat('A', 20_000)])
        ->assertOk()
        ->assertJsonPath('data.result', PaymentCallback::RESULT_UNKNOWN);

    $this->call(
        'POST',
        '/api/v1/payments/callback',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        '{not-json',
    )->assertOk()->assertJsonPath('data.result', PaymentCallback::RESULT_UNKNOWN);

    expect($payment->refresh()->application_status)->toBe(Payment::APPLICATION_UNAPPLIED)
        ->and(PaymentRefund::query()->count())->toBe(0);
});

it('enforces authentication and ownership on payment endpoints', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-auth');

    $this->getJson('/api/v1/payments/'.$payment->getKey())->assertUnauthorized();
    $this->postJson('/api/v1/orders/'.$this->order->getKey().'/payments', [])->assertUnauthorized();

    Sanctum::actingAs($this->supplier, ['identity:read']);
    $this->getJson('/api/v1/payments/'.$payment->getKey())->assertNotFound();
    $this->postJson('/api/v1/orders/'.$this->order->getKey().'/payments', [])->assertNotFound();

    Sanctum::actingAs(User::query()->findOrFail($this->buyer->getKey()), ['identity:read']);
    $this->getJson('/api/v1/payments/'.$payment->getKey())->assertOk();
});

it('emits OrderPaid once when the capture transaction deadlock-retries', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-deadlock-event');
    fakeGatewayCapture($payment);

    $calls = 0;

    Event::listen(OrderPaid::class, function () use (&$calls): void {
        $calls++;
        if ($calls === 1 && DB::transactionLevel() > 1) {
            $pdo = new PDOException('deadlock', 40001);
            throw new QueryException('mysql', 'select 1', [], $pdo);
        }
    });

    $outcome = paymentsCallback(['reference' => $payment->reference]);

    expect($outcome->result)->toBe(PaymentCallback::RESULT_APPLIED)
        ->and($calls)->toBe(1)
        ->and($this->order->fresh()->status)->toBe(Order::STATUS_PAID);
});

it('never emits OrderPaid for late or mismatched captures', function (): void {
    Event::fake([OrderPaid::class]);

    $mismatch = paymentsStart($this->buyer, $this->order, 'pay-no-event-mismatch');
    fakeGatewayCapture($mismatch, 1_999_999);
    expect(paymentsCallback(['reference' => $mismatch->reference])->result)->toBe(PaymentCallback::RESULT_MISMATCH);

    $quote = commerceAddToCart($this->buyer, $this->product, 1);
    $order = commercePlace($this->buyer, $quote, 'order-no-event-late');
    $late = paymentsStart($this->buyer, $order, 'pay-no-event-late');
    $order->forceFill(['expires_at' => now()->subMinute()])->save();
    app(ExpireUnpaidOrders::class)->expire((int) $order->getKey());
    fakeGatewayCapture($late);
    expect(paymentsCallback(['reference' => $late->reference])->result)->toBe(PaymentCallback::RESULT_LATE_CAPTURE);

    Event::assertNotDispatched(OrderPaid::class);
});

it('keeps refund uniqueness and refund amount equal to the captured amount', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-refund-shape');
    $payment->forceFill([
        'status' => Payment::STATUS_CAPTURED,
        'captured_amount' => 1_750_000,
    ])->save();

    $first = app(RequestRefund::class)
        ->request($payment, 1_750_000, PaymentRefund::REASON_LATE_CAPTURE);
    $second = app(RequestRefund::class)
        ->request($payment, 9_999_999, PaymentRefund::REASON_LATE_CAPTURE);

    expect($second->getKey())->toBe($first->getKey())
        ->and((int) $second->amount)->toBe(1_750_000)
        ->and(PaymentRefund::query()->count())->toBe(1);

    expect(fn () => DB::table('pay_refunds')->insert([
        'public_id' => (string) Str::ulid(),
        'payment_id' => $payment->getKey(),
        'order_id' => $payment->order_id,
        'amount' => 1,
        'reason_code' => PaymentRefund::REASON_MISMATCH,
        'status' => PaymentRefund::STATUS_REQUESTED,
        'reference' => 'refund:duplicate:attempt',
        'requested_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});
