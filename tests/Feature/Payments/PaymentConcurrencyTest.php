<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

/*
 * Two callbacks for the same verified capture, at the same instant, in two OS processes.
 *
 * Exactly one may apply: the payment row lock serialises them, the loser re-reads
 * `application_status='applied'` and stops as a duplicate. Remove the lock and both read
 * `unapplied`; the second then finds a paid order and posts a late refund — which is exactly
 * what this test refuses.
 *
 * Like StockRaceTest this cannot use `RefreshDatabase`: the workers are separate connections
 * and need committed rows.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');

    $this->seed(RolePermissionSeeder::class);
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

it('captures once when two callbacks race in real processes', function (): void {
    $supplier = commerceSupplier('09121340001');
    $product = commerceProduct($supplier, stock: 5);
    $buyer = commerceBuyer('09121340002');

    $quote = commerceAddToCart($buyer, $product, 2);
    $order = commercePlace($buyer, $quote, 'order-race-pay');

    $payment = paymentsStart($buyer, $order, 'pay-race');
    fakeGatewayCapture($payment);

    $startAt = microtime(true) + 1.5;

    $worker = function () use ($payment, $startAt): Process {
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/payment-callback-worker.php'), $payment->reference, (string) $startAt],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'APP_KEY' => 'base64:oETmxEg0jmqQyvVJLsBANn7wVi3Q2AsIcKW7FYUPgsM=',
                'DB_CONNECTION' => 'mysql',
                'DB_HOST' => 'mysql',
                'DB_PORT' => '3306',
                'DB_DATABASE' => 'dekolife_test',
                'DB_USERNAME' => 'dekolife',
                'DB_PASSWORD' => 'secret',
                'CACHE_STORE' => 'array',
                'SESSION_DRIVER' => 'array',
                'QUEUE_CONNECTION' => 'sync',
            ],
        );

        $process->setTimeout(60);
        $process->start();

        return $process;
    };

    $a = $worker();
    $b = $worker();

    $a->wait();
    $b->wait();

    $outcomes = collect([$a->getOutput(), $b->getOutput()])
        ->map(static fn (string $out): string => trim($out))
        ->sort()
        ->values()
        ->all();

    expect($outcomes)->toBe(['result:applied', 'result:duplicate']);

    $payment->refresh();
    $order = $order->fresh();
    $stock = StockItem::query()->where('product_id', $product->getKey())->firstOrFail();

    expect($payment->application_status)->toBe(Payment::APPLICATION_APPLIED)
        ->and($payment->status)->toBe(Payment::STATUS_CAPTURED)
        ->and($order->status)->toBe(Order::STATUS_PAID)
        ->and((int) $order->paid_amount)->toBe(2_000_000)
        ->and(PaymentRefund::query()->count())->toBe(0)
        ->and(StockReservation::query()->where('status', StockReservation::STATUS_COMMITTED)->count())->toBe(1)
        ->and($stock->on_hand)->toBe(3)
        ->and($stock->reserved)->toBe(0)
        ->and(PaymentCallback::query()->where('result', PaymentCallback::RESULT_APPLIED)->count())->toBe(1)
        ->and(PaymentCallback::query()->where('result', PaymentCallback::RESULT_DUPLICATE)->count())->toBe(1);
});

function spawnPaymentRaceWorker(string $action, string $id, float $startAt): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('tests/Support/payment-race-worker.php'), $action, $id, (string) $startAt],
        base_path(),
        [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:oETmxEg0jmqQyvVJLsBANn7wVi3Q2AsIcKW7FYUPgsM=',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => 'mysql',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'dekolife_test',
            'DB_USERNAME' => 'dekolife',
            'DB_PASSWORD' => 'secret',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ],
    );

    $process->setTimeout(60);
    $process->start();

    return $process;
}

function paymentRaceOutputs(Process ...$workers): array
{
    foreach ($workers as $worker) {
        $worker->wait();
    }

    return collect($workers)
        ->map(static fn (Process $worker): string => trim($worker->getOutput()))
        ->values()
        ->all();
}

it('keeps expiry, cancel and refund races money-safe in two processes', function (): void {
    $supplier = commerceSupplier('09121340011');
    $product = commerceProduct($supplier, stock: 5);
    $buyer = commerceBuyer('09121340012');

    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, 'order-race-expire-paid');
    $payment = paymentsStart($buyer, $order, 'pay-race-expire-paid');
    fakeGatewayCapture($payment);

    $startAt = microtime(true) + 1.5;
    $order->forceFill([
        'expires_at' => Carbon::createFromTimestampMs((int) round(($startAt + 15.0) * 1000), (string) config('app.timezone')),
    ])->save();

    $outputs = paymentRaceOutputs(
        spawnPaymentRaceWorker('callback', $payment->reference, $startAt),
        spawnPaymentRaceWorker('expire', (string) $order->getKey(), $startAt),
    );

    expect($outputs)->toContain('result:applied');
    expect($outputs)->not->toContain('error:');

    $order->refresh();
    $stock = StockItem::query()->where('product_id', $product->getKey())->firstOrFail();

    expect($order->status)->toBe(Order::STATUS_PAID)
        ->and(PaymentRefund::query()->where('payment_id', $payment->getKey())->count())->toBe(0)
        ->and($payment->refresh()->application_status)->toBe(Payment::APPLICATION_APPLIED)
        ->and($stock->on_hand)->toBe(4)
        ->and($stock->reserved)->toBe(0);

    $supplier = commerceSupplier('09121340021');
    $product = commerceProduct($supplier, stock: 5);
    $buyer = commerceBuyer('09121340022');

    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, 'order-race-expire-late');
    $payment = paymentsStart($buyer, $order, 'pay-race-expire-late');
    fakeGatewayCapture($payment);

    $startAt = microtime(true) + 1.5;
    $order->forceFill([
        'expires_at' => Carbon::createFromTimestampMs((int) round(($startAt - 0.2) * 1000), (string) config('app.timezone')),
    ])->save();

    $outputs = paymentRaceOutputs(
        spawnPaymentRaceWorker('callback', $payment->reference, $startAt),
        spawnPaymentRaceWorker('expire', (string) $order->getKey(), $startAt),
    );

    expect($outputs)->toContain('result:late_capture')
        ->and($outputs)->toContain('result:expired')
        ->and($outputs)->not->toContain('error:');

    $order->refresh();
    $stock = StockItem::query()->where('product_id', $product->getKey())->firstOrFail();

    expect($order->status)->toBe(Order::STATUS_EXPIRED)
        ->and($payment->refresh()->application_status)->toBe(Payment::APPLICATION_LATE_CAPTURE)
        ->and(PaymentRefund::query()->where('payment_id', $payment->getKey())->count())->toBe(1)
        ->and((int) PaymentRefund::query()->where('payment_id', $payment->getKey())->sole()->amount)->toBe(1_000_000)
        ->and($stock->on_hand)->toBe(5)
        ->and($stock->reserved)->toBe(0);

    $supplier = commerceSupplier('09121340031');
    $product = commerceProduct($supplier, stock: 5);
    $buyer = commerceBuyer('09121340032');

    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, 'order-race-cancel');
    $payment = paymentsStart($buyer, $order, 'pay-race-cancel');
    fakeGatewayCapture($payment);

    $startAt = microtime(true) + 1.5;

    $outputs = paymentRaceOutputs(
        spawnPaymentRaceWorker('callback', $payment->reference, $startAt),
        spawnPaymentRaceWorker('cancel', (string) $order->getKey(), $startAt),
    );

    expect($outputs)->not->toContain('error:');

    $order->refresh();
    $stock = StockItem::query()->where('product_id', $product->getKey())->firstOrFail();

    if ($order->status === Order::STATUS_PAID) {
        expect($outputs)->toContain('result:applied')
            ->and($outputs)->toContain('refused:order_not_cancellable')
            ->and(PaymentRefund::query()->where('payment_id', $payment->getKey())->count())->toBe(0)
            ->and($stock->on_hand)->toBe(4)
            ->and($stock->reserved)->toBe(0);
    } else {
        expect($order->status)->toBe(Order::STATUS_CANCELLED)
            ->and($outputs)->toContain('result:late_capture')
            ->and($outputs)->toContain('result:cancelled')
            ->and(PaymentRefund::query()->where('payment_id', $payment->getKey())->count())->toBe(1)
            ->and($stock->on_hand)->toBe(5)
            ->and($stock->reserved)->toBe(0);
    }

    $supplier = commerceSupplier('09121340041');
    $product = commerceProduct($supplier, stock: 5);
    $buyer = commerceBuyer('09121340042');

    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, 'order-race-refund');
    $payment = paymentsStart($buyer, $order, 'pay-race-refund');
    $payment->forceFill([
        'status' => Payment::STATUS_CAPTURED,
        'captured_amount' => 1_000_000,
    ])->save();

    $startAt = microtime(true) + 1.5;

    $outputs = paymentRaceOutputs(
        spawnPaymentRaceWorker('refund', (string) $payment->getKey(), $startAt),
        spawnPaymentRaceWorker('refund', (string) $payment->getKey(), $startAt),
    );

    expect($outputs[0])->toStartWith('result:refund:')
        ->and($outputs[1])->toBe($outputs[0])
        ->and(PaymentRefund::query()->where('payment_id', $payment->getKey())->count())->toBe(1)
        ->and((int) PaymentRefund::query()->where('payment_id', $payment->getKey())->sole()->amount)->toBe(1_000_000);
});
