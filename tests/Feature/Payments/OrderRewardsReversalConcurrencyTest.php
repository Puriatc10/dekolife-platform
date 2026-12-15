<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

/*
 * Real two-process concurrency checks for reward reversals (both RequestRefund and direct
 * OrderRewardsReversal) against the MySQL schema.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');

    $this->seed(RolePermissionSeeder::class);
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

function spawnRewardsRaceWorker(string $action, int $id, float $startAt): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('tests/Support/rewards-race-worker.php'), $action, (string) $id, (string) $startAt],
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

it('reverses points and commissions exactly once when two processes race reversal', function (): void {
    $supplier = commerceSupplier('09121420001');
    $buyer = commerceBuyer('09121420002');
    $product = commerceProduct($supplier, stock: 5);

    /** @var User $marketer */
    $marketer = catalogConsumer([RoleCode::Marketer], '09121420003', 'بازاریاب مسابقه برگشت');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $quote = commerceAddToCart($buyer, $product, 2);
    $order = commercePlace($buyer, $quote, 'order-rev-race');
    $payment = paymentsStart($buyer, $order, 'pay-rev-race');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED);

    $startAt = microtime(true) + 1.5;

    $a = spawnRewardsRaceWorker('reverse-rewards', (int) $order->getKey(), $startAt);
    $b = spawnRewardsRaceWorker('reverse-rewards', (int) $order->getKey(), $startAt);

    $a->wait();
    $b->wait();

    expect(trim($a->getOutput()))->toBe('result:reversed')
        ->and(trim($b->getOutput()))->toBe('result:reversed');

    $reverses = PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:reverse')->get();
    $commReverses = Commission::query()
        ->where('order_id', $order->getKey())
        ->where('entry_type', Commission::ENTRY_REVERSE)
        ->get();

    expect($reverses)->toHaveCount(1)
        ->and((int) $reverses->sole()->points)->toBe(-200)
        ->and(commercePoints()->balanceFor($buyer))->toBe(0)
        ->and($commReverses)->toHaveCount(1)
        ->and((int) $commReverses->sole()->amount)->toBe(-100_000)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);
});

it('reverses rewards once when two processes race RequestRefund simultaneously', function (): void {
    $supplier = commerceSupplier('09121420011');
    $buyer = commerceBuyer('09121420012');
    $product = commerceProduct($supplier, stock: 5);

    /** @var User $marketer */
    $marketer = catalogConsumer([RoleCode::Marketer], '09121420013', 'بازاریاب مسابقه ریفاند');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $quote = commerceAddToCart($buyer, $product, 2);
    $order = commercePlace($buyer, $quote, 'order-refund-race-2');
    $payment = paymentsStart($buyer, $order, 'pay-refund-race-2');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED);

    $startAt = microtime(true) + 1.5;

    $a = spawnRewardsRaceWorker('reverse-refund', (int) $payment->getKey(), $startAt);
    $b = spawnRewardsRaceWorker('reverse-refund', (int) $payment->getKey(), $startAt);

    $a->wait();
    $b->wait();

    expect(trim($a->getOutput()))->toStartWith('result:refund:')
        ->and(trim($b->getOutput()))->toBe(trim($a->getOutput()));

    expect(PaymentRefund::query()->where('payment_id', $payment->getKey())->count())->toBe(1)
        ->and(PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:reverse')->count())->toBe(1)
        ->and(Commission::query()->where('order_id', $order->getKey())->where('entry_type', Commission::ENTRY_REVERSE)->count())->toBe(1)
        ->and(commercePoints()->balanceFor($buyer))->toBe(0)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);
});

it('nets to zero when OrderPaid reward crediting races RequestRefund across two processes', function (): void {
    $supplier = commerceSupplier('09121420021');
    $buyer = commerceBuyer('09121420022');
    $product = commerceProduct($supplier, stock: 5);

    /** @var User $marketer */
    $marketer = catalogConsumer([RoleCode::Marketer], '09121420023', 'بازاریاب مسابقه همزمان');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $quote = commerceAddToCart($buyer, $product, 2);
    $order = commercePlace($buyer, $quote, 'order-credit-vs-refund-race');
    $payment = paymentsStart($buyer, $order, 'pay-credit-vs-refund-race');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe(PaymentCallback::RESULT_APPLIED);

    // Simulate a refund arriving right as delayed OrderPaid listeners run concurrently.
    PointEntry::query()->where('source_id', $order->getKey())->delete();
    Commission::query()->where('order_id', $order->getKey())->delete();

    $startAt = microtime(true) + 1.5;

    $credit = spawnRewardsRaceWorker('credit-paid', (int) $order->getKey(), $startAt);
    $refund = spawnRewardsRaceWorker('reverse-refund', (int) $payment->getKey(), $startAt);

    $credit->wait();
    $refund->wait();

    expect(trim($credit->getOutput()))->toBe('result:credited')
        ->and(trim($refund->getOutput()))->toStartWith('result:refund:');

    expect(commercePoints()->balanceFor($buyer))->toBe(0)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);
});
