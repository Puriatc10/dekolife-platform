<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Models\Order;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

/*
 * The last-unit race, run for real: two OS processes attempt the same checkout at the same
 * instant and exactly one order exists afterwards (ADR-0013 §2, RV-03/RV-08).
 *
 * This test deliberately does **not** use `RefreshDatabase`/`DatabaseMigrations`: the workers
 * are separate connections, so the fixture rows must be committed rather than living inside
 * this test's transaction — and `migrate:rollback` cannot be the teardown, because a `down()`
 * inherited from main (`add_referral_attribution`) fails on MySQL 8.4. `migrate:fresh` is
 * honest about that and leaves the schema the next test expects.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');

    $this->seed(RolePermissionSeeder::class);
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

it('lets exactly one of two racing buyers take the last unit', function (): void {
    $supplier = commerceSupplier('09121320001');
    $product = commerceProduct($supplier, stock: 1);

    $buyerA = commerceBuyer('09121320002');
    $buyerB = commerceBuyer('09121320003');

    $quoteA = commerceAddToCart($buyerA, $product, 1);
    $quoteB = commerceAddToCart($buyerB, $product, 1);

    $startAt = microtime(true) + 1.5;

    $worker = function (int $buyerId, string $hash, string $key) use ($startAt): Process {
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/race-worker.php'), (string) $buyerId, $hash, $key, (string) $startAt],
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

    $a = $worker((int) $buyerA->getKey(), (string) $quoteA['quote_hash'], 'race-a');
    $b = $worker((int) $buyerB->getKey(), (string) $quoteB['quote_hash'], 'race-b');

    $a->wait();
    $b->wait();

    $outcomes = [$a->getOutput(), $b->getOutput()];

    $placed = array_filter($outcomes, static fn (string $out): bool => str_starts_with(trim($out), 'placed:'));
    $refused = array_filter($outcomes, static fn (string $out): bool => str_starts_with(trim($out), 'refused:'));

    expect($placed)->toHaveCount(1, 'دقیقاً یک خریدار باید موفق شود. خروجی: '.json_encode($outcomes))
        ->and($refused)->toHaveCount(1)
        ->and(trim((string) array_values($refused)[0]))
        ->toBe('refused:'.InsufficientStockException::class);

    // The database agrees with the processes: one order, one hold, one reserved unit.
    expect(Order::query()->count())->toBe(1)
        ->and(StockReservation::query()->where('status', StockReservation::STATUS_HELD)->count())->toBe(1)
        ->and(StockItem::query()->where('product_id', $product->id)->value('reserved'))->toBe(1)
        ->and(StockItem::query()->where('product_id', $product->id)->value('on_hand'))->toBe(1);
});
