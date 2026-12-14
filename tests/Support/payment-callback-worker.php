<?php

declare(strict_types=1);

/*
 * One payment callback, in its own PHP process, against the real MySQL schema.
 *
 * `tests/Feature/Payments/PaymentConcurrencyTest.php` starts two of these at the same instant
 * so the payment row lock is genuinely contended: the winner applies the capture, the loser
 * blocks on `SELECT … FOR UPDATE`, then re-reads `application_status='applied'` and becomes a
 * duplicate. A single-process test cannot produce that interleaving, so this worker exists.
 *
 * usage: php tests/Support/payment-callback-worker.php <reference> <startAtFloat>
 */

use App\Modules\Payments\Application\HandlePaymentCallback;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$reference = (string) ($argv[1] ?? '');
$startAt = (float) ($argv[2] ?? 0);

// Line both workers up on the same instant instead of letting process start-up decide.
while (microtime(true) < $startAt) {
    usleep(1000);
}

try {
    $outcome = app(HandlePaymentCallback::class)->handle([
        'reference' => $reference,
        'status' => 'success',
    ]);

    echo 'result:'.$outcome->result.PHP_EOL;
} catch (Throwable $e) {
    echo 'error:'.$e::class.' '.$e->getMessage().PHP_EOL;
}
