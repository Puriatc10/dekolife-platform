<?php

declare(strict_types=1);

/*
 * One fulfilment command in its own PHP process against the real MySQL schema.
 *
 * usage: php tests/Support/fulfilment-race-worker.php <action> <subOrderId> <actorId> <startAtFloat>
 *   confirm  actor = supplier user
 *   cancel   actor = admin user
 */

use App\Models\User;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = (string) ($argv[1] ?? '');
$subOrderId = (int) ($argv[2] ?? 0);
$actorId = (int) ($argv[3] ?? 0);
$startAt = (float) ($argv[4] ?? 0);

while (microtime(true) < $startAt) {
    usleep(1000);
}

try {
    $actor = User::query()->findOrFail($actorId);
    $subOrder = SubOrder::query()->findOrFail($subOrderId);
    $service = app(FulfilmentService::class);

    switch ($action) {
        case 'confirm':
            $result = $service->confirm($actor, $subOrder);
            echo 'result:ok:'.$result->status.PHP_EOL;
            break;

        case 'ship':
            $result = $service->ship($actor, $subOrder, (string) ($argv[5] ?? 'WB-RACE'));
            echo 'result:ok:'.$result->status.PHP_EOL;
            break;

        case 'deliver':
            $result = $service->deliver($actor, $subOrder);
            echo 'result:ok:'.$result->status.PHP_EOL;
            break;

        case 'cancel':
            $result = $service->cancel($actor, $subOrder);
            echo 'result:ok:'.$result->status.PHP_EOL;
            break;

        default:
            echo 'error:unknown_action'.PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'error:'.$e::class.' '.$e->getMessage().PHP_EOL;
}
