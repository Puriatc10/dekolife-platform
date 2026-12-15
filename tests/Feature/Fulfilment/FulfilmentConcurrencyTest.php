<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

/*
 * Real two-process race between supplier confirm and admin cancel on one paid sub-order.
 * Ends in one consistent state and at most one refund.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');
    $this->seed(RolePermissionSeeder::class);
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

function spawnFulfilmentRaceWorker(string $action, int $subOrderId, int $actorId, float $startAt): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('tests/Support/fulfilment-race-worker.php'), $action, (string) $subOrderId, (string) $actorId, (string) $startAt],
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

it('ends concurrent confirm and cancel in one consistent state with at most one refund', function (): void {
    $supplier = commerceSupplier('09121520001');
    $buyer = commerceBuyer('09121520002');
    $admin = catalogConsumer([RoleCode::Admin], '09121520003', 'مدیر مسابقه');
    $product = commerceProduct($supplier, stock: 5);

    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, 'fulfil-race-order');
    $payment = paymentsStart($buyer, $order, 'fulfil-race-pay');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe('applied');

    $subOrder = SubOrder::query()->where('order_id', $order->getKey())->sole();
    expect($subOrder->status)->toBe(SubOrder::STATUS_PAID);

    $startAt = microtime(true) + 1.5;

    $confirm = spawnFulfilmentRaceWorker('confirm', (int) $subOrder->getKey(), (int) $supplier->getKey(), $startAt);
    $cancel = spawnFulfilmentRaceWorker('cancel', (int) $subOrder->getKey(), (int) $admin->getKey(), $startAt);

    $confirm->wait();
    $cancel->wait();

    $outputs = [trim($confirm->getOutput()), trim($cancel->getOutput())];
    $ok = array_values(array_filter($outputs, static fn (string $o): bool => str_starts_with($o, 'result:ok:')));
    $refused = array_values(array_filter($outputs, static fn (string $o): bool => str_starts_with($o, 'error:') && str_contains($o, 'SubOrderTransitionException')));

    expect($ok)->toHaveCount(1)
        ->and($refused)->toHaveCount(1);

    $state = $subOrder->fresh();
    $transitions = OrderStatusHistory::query()
        ->where('sub_order_id', $subOrder->getKey())
        ->where('from_status', SubOrder::STATUS_PAID)
        ->count();

    expect($transitions)->toBe(1)
        ->and(in_array($state->status, [SubOrder::STATUS_CONFIRMED, SubOrder::STATUS_CANCELLED], true))->toBeTrue();

    $refunds = PaymentRefund::query()->where('order_id', $order->getKey())->get();

    if ($state->status === SubOrder::STATUS_CANCELLED) {
        expect($refunds)->toHaveCount(1)
            ->and($refunds->sole()->reason_code)->toBe(PaymentRefund::REASON_CANCELLATION)
            ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED);
    } else {
        expect($refunds)->toHaveCount(0)
            ->and($order->fresh()->status)->toBe(Order::STATUS_PROCESSING);
    }
});
