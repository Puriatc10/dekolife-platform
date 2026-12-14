<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Application\ExpireUnpaidOrders;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

/*
 * Week 4 of the MVP scope: one gateway, server-verified exact capture, idempotent callbacks,
 * late money refunded once (ADR-0014 §§3–7, DEC-112).
 *
 * Each test is one falsifiable rule of the money path.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier();
    $this->buyer = commerceBuyer();
    $this->stockUnits = 10;
    $this->product = commerceProduct($this->supplier, stock: $this->stockUnits);

    $quote = commerceAddToCart($this->buyer, $this->product, 2);
    $this->order = commercePlace($this->buyer, $quote, 'order-week4');
});

it('creates the payment attempt from the order total, never from the request', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-amount', [
        'amount' => 1,
        'total_amount' => 1,
        'grand_total_amount' => 1,
        'paid_amount' => 1,
    ]);

    expect((int) $payment->amount)->toBe($this->order->grand_total_amount)
        ->and((int) $payment->amount)->toBe(2_000_000)
        ->and($payment->status)->toBe(Payment::STATUS_PENDING)
        ->and($payment->application_status)->toBe(Payment::APPLICATION_UNAPPLIED)
        ->and((int) $payment->order_id)->toBe((int) $this->order->getKey());

    $audit = DB::table('adm_audit_logs')
        ->where('event', 'payments.start.client_amount_ignored')
        ->orderByDesc('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and(json_decode((string) $audit->changes, true)['fields'])
        ->toContain('amount', 'total_amount', 'grand_total_amount', 'paid_amount');
});

it('returns 404 when buyer A tries to pay or read buyer B payment', function (): void {
    $otherBuyer = commerceBuyer('09121330002');
    $otherQuote = commerceAddToCart($otherBuyer, $this->product, 1);
    $otherOrder = commercePlace($otherBuyer, $otherQuote, 'order-other-buyer');
    $otherPayment = paymentsStart($otherBuyer, $otherOrder, 'pay-other-buyer');

    Sanctum::actingAs($this->buyer, ['identity:read']);

    $this->postJson('/api/v1/orders/'.$otherOrder->getKey().'/payments', [])->assertNotFound();
    $this->getJson('/api/v1/payments/'.$otherPayment->getKey())->assertNotFound();
});

it('never lets two payments share one gateway reference', function (): void {
    $first = paymentsStart($this->buyer, $this->order, 'pay-one');
    $first->forceFill(['gateway_reference' => 'BANK-REF-UNIQUE-1'])->save();

    $otherBuyer = commerceBuyer('09121330003');
    $otherQuote = commerceAddToCart($otherBuyer, $this->product, 1);
    $otherOrder = commercePlace($otherBuyer, $otherQuote, 'order-ref-2');
    $second = paymentsStart($otherBuyer, $otherOrder, 'pay-two');

    expect(fn () => $second->forceFill(['gateway_reference' => 'BANK-REF-UNIQUE-1'])->save())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('captures exactly once on a replayed callback and commits the stock once', function (): void {
    Event::fake([OrderPaid::class]);

    $payment = paymentsStart($this->buyer, $this->order, 'pay-replay');
    fakeGatewayCapture($payment);

    $first = paymentsCallback(['reference' => $payment->reference, 'status' => 'success']);
    $second = paymentsCallback(['reference' => $payment->reference, 'status' => 'success']);

    expect($first->result)->toBe(PaymentCallback::RESULT_APPLIED)
        ->and($second->result)->toBe(PaymentCallback::RESULT_DUPLICATE);

    $payment->refresh();
    $order = $this->order->fresh();
    $stock = StockItem::query()->where('product_id', $this->product->getKey())->firstOrFail();

    expect($payment->application_status)->toBe(Payment::APPLICATION_APPLIED)
        ->and($payment->status)->toBe(Payment::STATUS_CAPTURED)
        ->and((int) $payment->captured_amount)->toBe(2_000_000)
        ->and($payment->gateway_reference)->not->toBeNull()
        ->and($order->status)->toBe(Order::STATUS_PAID)
        ->and($order->payment_status)->toBe(Order::PAYMENT_PAID)
        ->and((int) $order->paid_amount)->toBe(2_000_000)
        ->and($stock->on_hand)->toBe($this->stockUnits - 2)
        ->and($stock->reserved)->toBe(0)
        ->and(StockReservation::query()->where('order_id', $order->getKey())->value('status'))
        ->toBe(StockReservation::STATUS_COMMITTED)
        ->and(PaymentRefund::query()->count())->toBe(0);

    // The sale movement is written once, with a deterministic reference.
    expect(StockMovement::query()->where('reason_code', StockMovement::REASON_SALE)->count())->toBe(1)
        ->and(StockMovement::query()->where('reference', 'like', 'reservation:%:commit')->count())->toBe(1);

    Event::assertDispatchedTimes(OrderPaid::class, 1);

    expect(PaymentCallback::query()->where('result', PaymentCallback::RESULT_APPLIED)->count())->toBe(1)
        ->and(PaymentCallback::query()->where('result', PaymentCallback::RESULT_DUPLICATE)->count())->toBe(1);
});

it('leaves everything untouched when a forged callback claims success', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-forged');

    // The fake gateway recorded no capture, so its server-side verify cannot confirm the claim.
    $outcome = paymentsCallback([
        'reference' => $payment->reference,
        'status' => 'success',
        'amount' => 2_000_000,
        'gateway_reference' => 'FORGED-REF',
    ]);

    expect($outcome->result)->toBe(PaymentCallback::RESULT_REJECTED);

    $payment->refresh();

    expect($payment->status)->toBe(Payment::STATUS_PENDING)
        ->and($payment->application_status)->toBe(Payment::APPLICATION_UNAPPLIED)
        ->and($payment->gateway_reference)->toBeNull()
        ->and((int) $this->order->fresh()->paid_amount)->toBe(0)
        ->and($this->order->fresh()->status)->toBe(Order::STATUS_AWAITING_PAYMENT)
        ->and(PaymentRefund::query()->count())->toBe(0)
        ->and(PaymentCallback::query()->where('result', PaymentCallback::RESULT_REJECTED)->count())->toBe(1);

    expect(DB::table('adm_audit_logs')->where('event', 'payments.callback.rejected')->exists())->toBeTrue();
});

it('rejects a wrong amount and refunds the verified money exactly once', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-mismatch');

    // Real money, but 1 Toman short of the stored intent.
    fakeGatewayCapture($payment, 1_999_999);

    $first = paymentsCallback(['reference' => $payment->reference]);
    $second = paymentsCallback(['reference' => $payment->reference]);

    expect($first->result)->toBe(PaymentCallback::RESULT_MISMATCH)
        ->and($second->result)->toBe(PaymentCallback::RESULT_DUPLICATE);

    $payment->refresh();

    expect($payment->status)->toBe(Payment::STATUS_MISMATCH)
        ->and($payment->application_status)->toBe(Payment::APPLICATION_UNAPPLIED)
        ->and((int) $payment->captured_amount)->toBe(1_999_999)
        ->and($payment->captured_at)->not->toBeNull()
        ->and($this->order->fresh()->status)->toBe(Order::STATUS_AWAITING_PAYMENT)
        ->and((int) $this->order->fresh()->paid_amount)->toBe(0);

    $refund = PaymentRefund::query()->sole();

    expect((int) $refund->amount)->toBe(1_999_999)
        ->and($refund->reason_code)->toBe(PaymentRefund::REASON_MISMATCH)
        ->and((int) $refund->payment_id)->toBe((int) $payment->getKey());

    // The replay cannot post a second refund.
    expect(PaymentRefund::query()->count())->toBe(1);
});

it('never activates an expired order and refunds a late capture once', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-late');

    // The hold window closes and the sweep releases the stock before the money verifies.
    $this->order->forceFill(['expires_at' => now()->subMinute()])->save();
    expect(app(ExpireUnpaidOrders::class)->expire((int) $this->order->getKey()))->toBeTrue();

    fakeGatewayCapture($payment);

    $first = paymentsCallback(['reference' => $payment->reference]);
    $second = paymentsCallback(['reference' => $payment->reference]);

    expect($first->result)->toBe(PaymentCallback::RESULT_LATE_CAPTURE)
        ->and($second->result)->toBe(PaymentCallback::RESULT_DUPLICATE);

    $payment->refresh();
    $order = $this->order->fresh();
    $stock = StockItem::query()->where('product_id', $this->product->getKey())->firstOrFail();

    expect($payment->status)->toBe(Payment::STATUS_CAPTURED)
        ->and($payment->application_status)->toBe(Payment::APPLICATION_LATE_CAPTURE)
        ->and((int) $payment->captured_amount)->toBe(2_000_000)
        ->and($order->status)->toBe(Order::STATUS_EXPIRED)
        ->and((int) $order->paid_amount)->toBe(0)
        ->and($stock->on_hand)->toBe($this->stockUnits)
        ->and($stock->reserved)->toBe(0)
        ->and(PaymentRefund::query()->count())->toBe(1);

    $refund = PaymentRefund::query()->sole();

    expect((int) $refund->amount)->toBe(2_000_000)
        ->and($refund->reason_code)->toBe(PaymentRefund::REASON_LATE_CAPTURE);
});
