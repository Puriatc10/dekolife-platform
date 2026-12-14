<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use App\Modules\Payments\Infrastructure\Gateway\FakeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    $this->supplier = commerceSupplier('09121350001');
    $this->buyer = commerceBuyer('09121350002');
    $this->product = commerceProduct($this->supplier, stock: 5);

    $quote = commerceAddToCart($this->buyer, $this->product, 1);
    $this->order = commercePlace($this->buyer, $quote, 'order-safety');
});

it('refuses FakeGateway and the demo pay endpoint in production', function (): void {
    $payment = paymentsStart($this->buyer, $this->order, 'pay-fake-prod');

    $original = app()->environment();
    $this->app['env'] = 'production';
    app()->forgetInstance(FakeGateway::class);

    try {
        expect(fn () => app(FakeGateway::class))->toThrow(RuntimeException::class);

        $this->postJson('/api/v1/payments/fake/pay', ['reference' => $payment->reference])
            ->assertNotFound();
    } finally {
        $this->app['env'] = $original;
        app()->forgetInstance(FakeGateway::class);
    }

    config(['payments.gateway' => 'zarinpal']);
    $this->postJson('/api/v1/payments/fake/pay', ['reference' => $payment->reference])
        ->assertNotFound();

    expect(DB::table('pay_fake_captures')->count())->toBe(0);
});

it('does not leak zarinpal credentials and survives timeout and garbage verify responses', function (): void {
    $secret = 'ZARINPAL-SECRET-MERCHANT-987654';
    config([
        'payments.gateway' => 'zarinpal',
        'payments.gateways.zarinpal.merchant_id' => $secret,
        'payments.callback_url' => 'https://example.test/api/v1/payments/callback',
    ]);

    $call = 0;
    Http::fake(function (Request $request) use (&$call) {
        if (str_contains($request->url(), 'request.json')) {
            return Http::response(['data' => ['code' => 100, 'authority' => 'AUTH-SAFE-1']], 200);
        }

        $call++;
        if ($call === 1) {
            throw new ConnectionException('connection timed out');
        }
        if ($call === 2) {
            return Http::response('<html>garbage</html>', 200);
        }

        return Http::response(['data' => ['code' => 100, 'ref_id' => ['not', 'scalar']]], 200);
    });

    $payment = paymentsStart($this->buyer, $this->order, 'pay-zarinpal');

    $timeout = paymentsCallback(['reference' => $payment->reference]);
    expect($timeout->result)->toBe(PaymentCallback::RESULT_REJECTED)
        ->and($payment->refresh()->status)->toBe(Payment::STATUS_PENDING)
        ->and($payment->application_status)->toBe(Payment::APPLICATION_UNAPPLIED)
        ->and($this->order->fresh()->status)->toBe(Order::STATUS_AWAITING_PAYMENT);

    $garbage = paymentsCallback(['reference' => $payment->reference]);
    expect($garbage->result)->toBe(PaymentCallback::RESULT_REJECTED)
        ->and($payment->refresh()->status)->toBe(Payment::STATUS_PENDING);

    $badRef = paymentsCallback(['reference' => $payment->reference]);
    expect($badRef->result)->toBe(PaymentCallback::RESULT_REJECTED)
        ->and($payment->refresh()->status)->toBe(Payment::STATUS_PENDING)
        ->and(PaymentRefund::query()->count())->toBe(0);

    $evidence = implode("\n", [
        (string) json_encode(PaymentCallback::query()->get()->toArray()),
        (string) json_encode(DB::table('adm_audit_logs')->get()),
        (string) json_encode($payment->toArray()),
    ]);

    expect($evidence)->not->toContain($secret)
        ->and(file_get_contents(base_path('.env.example')))->toContain("PAYMENT_ZARINPAL_MERCHANT_ID=\n");
});
