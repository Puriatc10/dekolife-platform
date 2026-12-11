<?php

declare(strict_types=1);

use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Domain\Models\StockItem;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Models\Order;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/*
 * Concurrency attacks on the checkout path, run as real OS processes so the row locks are
 * genuinely contended (ADR-0013 §2). Committed fixtures are required, so `migrate:fresh`
 * replaces RefreshDatabase — and it cannot use rollback teardown for the same reason.
 */

beforeEach(function (): void {
    Artisan::call('migrate:fresh');

    $this->seed(RolePermissionSeeder::class);
});

afterEach(function (): void {
    Artisan::call('migrate:fresh');
});

/** Start one checkout attempt per entry, all spinning on the same wall-clock instant. */
function commerceRace(array $attempts, ?float $startAt = null): array
{
    $startAt ??= microtime(true) + 1.5;

    $workers = [];

    foreach ($attempts as $attempt) {
        [$buyerId, $hash, $key] = $attempt;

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

        $workers[] = $process;
    }

    foreach ($workers as $process) {
        $process->wait();
    }

    return array_map(static fn (Process $process): string => trim($process->getOutput().$process->getErrorOutput()), $workers);
}

it('gives the last unit to exactly one of three racing processes', function (): void {
    $supplier = commerceSupplier('09121330001');
    $product = commerceProduct($supplier, stock: 1);

    $attempts = [];

    foreach (['09121330002', '09121330003', '09121330004'] as $index => $mobile) {
        $buyer = commerceBuyer($mobile);
        $quote = commerceAddToCart($buyer, $product, 1);
        $attempts[] = [(int) $buyer->getKey(), (string) $quote['quote_hash'], 'three-race-'.$index];
    }

    $outcomes = commerceRace($attempts);

    $placed = array_filter($outcomes, static fn (string $out): bool => str_starts_with($out, 'placed:'));
    $refused = array_filter($outcomes, static fn (string $out): bool => $out === 'refused:'.InsufficientStockException::class);

    expect($placed)->toHaveCount(1, 'خروجی: '.json_encode($outcomes))
        ->and($refused)->toHaveCount(2, 'خروجی: '.json_encode($outcomes))
        ->and(Order::query()->count())->toBe(1)
        ->and(StockReservation::query()->where('status', StockReservation::STATUS_HELD)->count())->toBe(1)
        ->and(StockItem::query()->where('product_id', $product->id)->value('reserved'))->toBe(1);
});

it('creates exactly one order when the same checkout is submitted twice at once', function (): void {
    $supplier = commerceSupplier('09121330011');
    $product = commerceProduct($supplier, stock: 5);
    $buyer = commerceBuyer('09121330012');

    $quote = commerceAddToCart($buyer, $product, 2);

    // A double click and a client retry after a timeout look identical: same key, same hash.
    $outcomes = commerceRace([
        [(int) $buyer->getKey(), (string) $quote['quote_hash'], 'double-1'],
        [(int) $buyer->getKey(), (string) $quote['quote_hash'], 'double-1'],
    ]);

    $ids = array_map(
        static fn (string $out): string => str_starts_with($out, 'placed:') ? $out : 'not-placed:'.$out,
        $outcomes,
    );

    expect(Order::query()->count())->toBe(1, 'خروجی: '.json_encode($outcomes))
        ->and(StockReservation::query()->count())->toBe(1)
        ->and(StockItem::query()->where('product_id', $product->id)->value('reserved'))->toBe(2);

    // Both requests answer with the same order, so the client never sees a failure for its own
    // successful checkout.
    expect(count(array_unique($ids)))->toBe(1, 'خروجی: '.json_encode($outcomes));
});

it('places two multi-supplier carts that list the same rows in opposite order', function (): void {
    $firstSupplier = commerceSupplier('09121330021');
    $secondSupplier = commerceSupplier('09121330022');

    $first = commerceProduct($firstSupplier, stock: 3);
    $second = commerceProduct($secondSupplier, stock: 3);

    $buyerA = commerceBuyer('09121330023');
    $buyerB = commerceBuyer('09121330024');

    // A adds first/second; B adds second/first. Unsorted locking is what would deadlock here.
    commerceAddToCart($buyerA, $first, 1);
    $quoteA = commerceCart()->add($buyerA, (int) $second->getKey(), null, 1);

    commerceAddToCart($buyerB, $second, 1);
    $quoteB = commerceCart()->add($buyerB, (int) $first->getKey(), null, 1);

    $outcomes = commerceRace([
        [(int) $buyerA->getKey(), (string) $quoteA['quote_hash'], 'opposite-a'],
        [(int) $buyerB->getKey(), (string) $quoteB['quote_hash'], 'opposite-b'],
    ]);

    expect(array_filter($outcomes, static fn (string $out): bool => str_starts_with($out, 'placed:')))
        ->toHaveCount(2, 'خروجی: '.json_encode($outcomes))
        ->and(Order::query()->count())->toBe(2)
        ->and(StockItem::query()->where('product_id', $first->id)->value('reserved'))->toBe(2)
        ->and(StockItem::query()->where('product_id', $second->id)->value('reserved'))->toBe(2);
});

it('takes stock row locks ascending whatever order the cart lists them', function (): void {
    $supplier = commerceSupplier('09121330031');
    $first = commerceProduct($supplier, stock: 5);
    $second = commerceProduct($supplier, stock: 5);

    $firstId = (int) StockItem::query()->where('product_id', $first->id)->value('id');
    $secondId = (int) StockItem::query()->where('product_id', $second->id)->value('id');

    // The duplicate branch above made these ids non-deterministic; the assertion below is about
    // relative order, so make sure the cart lists the larger id first.
    [$high, $low] = $firstId > $secondId ? [$first, $second] : [$second, $first];

    $buyer = commerceBuyer('09121330032');

    $locked = [];
    $recording = true;

    DB::listen(function ($query) use (&$locked, &$recording): void {
        if (! $recording) {
            return;
        }

        $sql = strtolower((string) $query->sql);

        if (str_contains($sql, 'stk_stock_items') && str_contains($sql, 'for update')) {
            $locked[] = (int) ($query->bindings[0] ?? 0);
        }
    });

    commerceAddToCart($buyer, $high, 1);
    $quote = commerceCart()->add($buyer, (int) $low->getKey(), null, 1);

    $order = commercePlace($buyer, $quote, 'order-1');

    $ascending = $locked;
    sort($ascending, SORT_NUMERIC);

    expect($locked)->toHaveCount(2)
        ->and($locked)->toBe($ascending, 'قفل‌ها باید صعودی گرفته شوند: '.json_encode($locked));

    // Releasing holds must use the same ascending order, not the reservation-insert order.
    $locked = [];
    $recording = true;

    commerceCheckout()->cancel($buyer, $order);

    $releaseLocks = array_values(array_unique($locked));
    $sortedRelease = $releaseLocks;
    sort($sortedRelease, SORT_NUMERIC);

    expect($releaseLocks)->toBe($sortedRelease, 'آزادسازی هم باید صعودی باشد: '.json_encode($locked));
});
