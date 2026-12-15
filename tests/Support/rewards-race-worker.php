<?php

declare(strict_types=1);

/*
 * One reward/reversal command in its own PHP process against the real MySQL schema.
 *
 * usage: php tests/Support/rewards-race-worker.php <action> <id> <startAtFloat>
 *   reverse-rewards  id = order id
 *   reverse-refund   id = payment id
 *   credit-paid      id = order id
 */

use App\Modules\Orders\Application\OrderRewardsReversal;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Application\RequestRefund;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$action = (string) ($argv[1] ?? '');
$id = (int) ($argv[2] ?? 0);
$startAt = (float) ($argv[3] ?? 0);

while (microtime(true) < $startAt) {
    usleep(1000);
}

try {
    switch ($action) {
        case 'reverse-rewards':
            app(OrderRewardsReversal::class)->reverseForOrder($id);
            echo 'result:reversed'.PHP_EOL;
            break;

        case 'reverse-refund':
            $payment = Payment::query()->findOrFail($id);
            $refund = app(RequestRefund::class)->request(
                $payment,
                (int) ($payment->captured_amount ?? $payment->amount),
                PaymentRefund::REASON_MISMATCH,
            );
            echo 'result:refund:'.$refund->getKey().':'.$refund->amount.PHP_EOL;
            break;

        case 'credit-paid':
            $order = Order::query()->findOrFail($id);
            $payment = Payment::query()
                ->where('order_id', $id)
                ->where('application_status', Payment::APPLICATION_APPLIED)
                ->firstOrFail();

            $subOrders = SubOrder::query()
                ->where('order_id', $id)
                ->orderBy('id')
                ->get()
                ->map(static fn (SubOrder $sub): array => [
                    'sub_order_id' => (int) $sub->getKey(),
                    'seller_user_id' => (int) $sub->seller_user_id,
                    'total_amount' => (int) $sub->total_amount,
                ])
                ->all();

            event(new OrderPaid(
                (int) $order->getKey(),
                (int) $payment->getKey(),
                (int) $order->paid_amount,
                now()->toIso8601String(),
                $subOrders,
            ));

            echo 'result:credited'.PHP_EOL;
            break;

        default:
            echo 'error:unknown_action'.PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'error:'.$e::class.' '.$e->getMessage().PHP_EOL;
}
