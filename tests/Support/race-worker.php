<?php

declare(strict_types=1);

/*
 * One checkout attempt, in its own PHP process, against the real MySQL schema.
 *
 * `tests/Feature/Commerce/StockRaceTest.php` starts two of these at the same instant so the
 * last unit is genuinely contended: the winner holds the `SELECT … FOR UPDATE` on the stock
 * row and the loser blocks until that commits, then re-reads `on_hand - reserved` and is
 * refused. A single-process test cannot produce that interleaving, so this worker exists.
 *
 * usage: php tests/Support/race-worker.php <buyerId> <quoteHash> <idempotencyKey> <startAtFloat>
 */

use App\Models\User;
use App\Modules\Orders\Application\CheckoutService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$buyerId = (int) ($argv[1] ?? 0);
$quoteHash = (string) ($argv[2] ?? '');
$key = (string) ($argv[3] ?? '');
$startAt = (float) ($argv[4] ?? 0);

// Line both workers up on the same instant instead of letting process start-up decide.
while (microtime(true) < $startAt) {
    usleep(1000);
}

$buyer = User::query()->whereKey($buyerId)->firstOrFail();

try {
    $order = app(CheckoutService::class)->place($buyer, $key, $quoteHash);

    echo 'placed:'.$order->getKey().PHP_EOL;
} catch (Throwable $e) {
    echo 'refused:'.$e::class.PHP_EOL;
}
