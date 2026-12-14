<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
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
