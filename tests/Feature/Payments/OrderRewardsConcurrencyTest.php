<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Payments\Domain\Models\PaymentCallback;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

/*
 * Two real callback processes for the same verified capture. Only the winner emits OrderPaid,
 * but the reward listeners must also be safe if the event is ever delivered twice: the unique
 * keys on the points ledger and the commission table are what keep it to one credit each.
 *
 * Like the other race tests this cannot use RefreshDatabase: the workers are separate
 * connections and need committed rows.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');

    $this->seed(RolePermissionSeeder::class);
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

function spawnRewardRaceWorker(string $reference, float $startAt): Process
{
    $process = new Process(
        [PHP_BINARY, base_path('tests/Support/payment-callback-worker.php'), $reference, (string) $startAt],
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

it('credits points and one commission when two processes replay one paid callback', function (): void {
    $supplier = commerceSupplier('09121370001');
    $buyer = commerceBuyer('09121370002');
    $product = commerceProduct($supplier, stock: 5);

    /** @var User $marketer */
    $marketer = catalogConsumer([RoleCode::Marketer], '09121370003', 'بازاریاب مسابقه');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $quote = commerceAddToCart($buyer, $product, 2);
    $order = commercePlace($buyer, $quote, 'order-rewards-race');
    $payment = paymentsStart($buyer, $order, 'pay-rewards-race');
    fakeGatewayCapture($payment);

    $startAt = microtime(true) + 1.5;

    $a = spawnRewardRaceWorker($payment->reference, $startAt);
    $b = spawnRewardRaceWorker($payment->reference, $startAt);

    $a->wait();
    $b->wait();

    $outcomes = collect([$a->getOutput(), $b->getOutput()])
        ->map(static fn (string $out): string => trim($out))
        ->sort()
        ->values()
        ->all();

    expect($outcomes)->toBe(['result:applied', 'result:duplicate']);

    $awards = PointEntry::query()->where('reference', 'order:'.$order->getKey().':points:award')->get();
    $commissions = Commission::query()->where('order_id', $order->getKey())->get();

    expect($awards)->toHaveCount(1)
        ->and((int) $awards->sole()->points)->toBe(200)
        ->and($commissions)->toHaveCount(1)
        ->and((int) $commissions->sole()->amount)->toBe(100_000)
        ->and($commissions->sole()->status)->toBe(Commission::STATUS_PENDING)
        ->and(PaymentCallback::query()->where('result', PaymentCallback::RESULT_APPLIED)->count())->toBe(1);
});
