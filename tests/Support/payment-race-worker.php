<?php

declare(strict_types=1);

/*
 * One payment/order command in its own PHP process, against the real MySQL schema.
 *
 * usage: php tests/Support/payment-race-worker.php <action> <id> <startAtFloat>
 *   callback  id = payment reference
 *   expire    id = order id
 *   cancel    id = order id
 *   refund    id = payment id
 */

use App\Models\User;
use App\Modules\Orders\Application\CheckoutService;
use App\Modules\Orders\Application\ExpireUnpaidOrders;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Payments\Application\HandlePaymentCallback;
use App\Modules\Payments\Application\RequestRefund;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use App\Shared\Commerce\CommerceException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = (string) ($argv[1] ?? '');
$id = (string) ($argv[2] ?? '');
$startAt = (float) ($argv[3] ?? 0);

while (microtime(true) < $startAt) {
    usleep(1000);
}

try {
    switch ($action) {
        case 'callback':
            $outcome = app(HandlePaymentCallback::class)->handle([
                'reference' => $id,
                'status' => 'success',
            ]);
            echo 'result:'.$outcome->result.PHP_EOL;
            break;

        case 'expire':
            $expired = app(ExpireUnpaidOrders::class)->expire((int) $id);
            echo 'result:'.($expired ? 'expired' : 'noop').PHP_EOL;
            break;

        case 'cancel':
            $order = Order::query()->findOrFail((int) $id);
            $buyer = User::query()->findOrFail((int) $order->buyer_user_id);
            app(CheckoutService::class)->cancel($buyer, $order);
            echo 'result:cancelled'.PHP_EOL;
            break;

        case 'refund':
            $payment = Payment::query()->findOrFail((int) $id);
            $refund = DB::transaction(function () use ($payment): PaymentRefund {
                $refund = app(RequestRefund::class)->request(
                    $payment,
                    (int) ($payment->captured_amount ?? $payment->amount),
                    PaymentRefund::REASON_LATE_CAPTURE,
                );
                usleep(150_000);

                return $refund;
            });
            echo 'result:refund:'.$refund->getKey().':'.$refund->amount.PHP_EOL;
            break;

        default:
            echo 'error:unknown_action'.PHP_EOL;
    }
} catch (CommerceException $e) {
    echo 'refused:'.$e->errorCode().PHP_EOL;
} catch (Throwable $e) {
    echo 'error:'.$e::class.' '.$e->getMessage().PHP_EOL;
}
