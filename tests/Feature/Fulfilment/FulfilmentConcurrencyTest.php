<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Orders\Application\FulfilmentService;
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

function spawnFulfilmentRaceWorker(string $action, int $subOrderId, int $actorId, float $startAt, ?string $extra = null): Process
{
    $args = [PHP_BINARY, base_path('tests/Support/fulfilment-race-worker.php'), $action, (string) $subOrderId, (string) $actorId, (string) $startAt];

    if ($extra !== null) {
        $args[] = $extra;
    }

    $process = new Process(
        $args,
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

it('serialises concurrent ship and admin cancel cleanly without double transitions or phantom refunds', function (): void {
    $supplierA = commerceSupplier('09121520011');
    $supplierB = commerceSupplier('09121520012');
    $buyer = commerceBuyer('09121520013');
    $admin = catalogConsumer([RoleCode::Admin], '09121520014', 'مدیر ارسال لغو');
    $marketer = catalogConsumer([RoleCode::Marketer], '09121520015', 'بازاریاب ارسال لغو');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $productA = commerceProduct($supplierA, stock: 5);
    $productB = commerceProduct($supplierB, stock: 5, prices: ['consumer' => ['amount' => 500_000]]);

    commerceAddToCart($buyer, $productA, 1);
    $quote = commerceCart()->add($buyer, (int) $productB->getKey(), null, 1);
    $order = commercePlace($buyer, $quote, 'ship-cancel-race');
    $payment = paymentsStart($buyer, $order, 'ship-cancel-pay');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe('applied');

    $subA = SubOrder::query()->where('order_id', $order->getKey())->where('seller_user_id', $supplierA->getKey())->sole();
    $subB = SubOrder::query()->where('order_id', $order->getKey())->where('seller_user_id', $supplierB->getKey())->sole();

    // Same confirmed sub-order: ship vs cancel -> ship succeeds, cancel refused with 409, no refund.
    app(FulfilmentService::class)->confirm($supplierA, $subA);

    $startSame = microtime(true) + 2.0;
    $shipSame = spawnFulfilmentRaceWorker('ship', (int) $subA->getKey(), (int) $supplierA->getKey(), $startSame, 'WB-RACE-A');
    $cancelSame = spawnFulfilmentRaceWorker('cancel', (int) $subA->getKey(), (int) $admin->getKey(), $startSame);
    $shipSame->wait();
    $cancelSame->wait();

    expect(trim($shipSame->getOutput()))->toBe('result:ok:shipped')
        ->and(trim($cancelSame->getOutput()))->toContain('SubOrderTransitionException')
        ->and($subA->fresh()->status)->toBe(SubOrder::STATUS_SHIPPED)
        ->and(PaymentRefund::query()->where('order_id', $order->getKey())->count())->toBe(0);

    // Different sub-orders of same order: ship confirmed subA vs cancel paid subB -> parent lock serialises.
    // Re-prepare a fresh order where subA is confirmed and subB is paid.
    $quote2 = commerceAddToCart($buyer, $productA, 1);
    $quote2 = commerceCart()->add($buyer, (int) $productB->getKey(), null, 1);
    $order2 = commercePlace($buyer, $quote2, 'ship-cancel-split');
    $payment2 = paymentsStart($buyer, $order2, 'ship-cancel-split-pay');
    fakeGatewayCapture($payment2);
    expect(paymentsCallback(['reference' => $payment2->reference])->result)->toBe('applied');

    $sub2A = SubOrder::query()->where('order_id', $order2->getKey())->where('seller_user_id', $supplierA->getKey())->sole();
    $sub2B = SubOrder::query()->where('order_id', $order2->getKey())->where('seller_user_id', $supplierB->getKey())->sole();
    app(FulfilmentService::class)->confirm($supplierA, $sub2A);

    $startSplit = microtime(true) + 2.0;
    $shipSplit = spawnFulfilmentRaceWorker('ship', (int) $sub2A->getKey(), (int) $supplierA->getKey(), $startSplit, 'WB-SPLIT-A');
    $cancelSplit = spawnFulfilmentRaceWorker('cancel', (int) $sub2B->getKey(), (int) $admin->getKey(), $startSplit);
    $shipSplit->wait();
    $cancelSplit->wait();

    expect(trim($shipSplit->getOutput()))->toBe('result:ok:shipped')
        ->and(trim($cancelSplit->getOutput()))->toBe('result:ok:cancelled')
        ->and($order2->fresh()->status)->toBe(Order::STATUS_PARTIALLY_CANCELLED)
        ->and((int) PaymentRefund::query()->where('order_id', $order2->getKey())->sole()->amount)->toBe((int) $sub2B->total_amount)
        ->and((int) Commission::query()->where('sub_order_id', $sub2A->getKey())->sum('amount'))->toBe(47_500)
        ->and((int) Commission::query()->where('sub_order_id', $sub2B->getKey())->sum('amount'))->toBe(0);
});

it('serialises concurrent deliver and admin cancel cleanly without refunding delivered sub-orders', function (): void {
    $supplierA = commerceSupplier('09121520021');
    $supplierB = commerceSupplier('09121520022');
    $buyer = commerceBuyer('09121520023');
    $admin = catalogConsumer([RoleCode::Admin], '09121520024', 'مدیر تحویل لغو');
    $productA = commerceProduct($supplierA, stock: 5);
    $productB = commerceProduct($supplierB, stock: 5, prices: ['consumer' => ['amount' => 500_000]]);

    commerceAddToCart($buyer, $productA, 1);
    $quote = commerceCart()->add($buyer, (int) $productB->getKey(), null, 1);
    $order = commercePlace($buyer, $quote, 'deliver-cancel-race');
    $payment = paymentsStart($buyer, $order, 'deliver-cancel-pay');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe('applied');

    $subA = SubOrder::query()->where('order_id', $order->getKey())->where('seller_user_id', $supplierA->getKey())->sole();
    $subB = SubOrder::query()->where('order_id', $order->getKey())->where('seller_user_id', $supplierB->getKey())->sole();

    $service = app(FulfilmentService::class);
    $service->confirm($supplierA, $subA);
    $service->ship($supplierA, $subA->fresh(), 'WB-DELIV-A');

    // Same shipped sub-order: deliver vs cancel -> deliver wins, cancel refused, no refund.
    $startSame = microtime(true) + 2.0;
    $deliverSame = spawnFulfilmentRaceWorker('deliver', (int) $subA->getKey(), (int) $buyer->getKey(), $startSame);
    $cancelSame = spawnFulfilmentRaceWorker('cancel', (int) $subA->getKey(), (int) $admin->getKey(), $startSame);
    $deliverSame->wait();
    $cancelSame->wait();

    expect(trim($deliverSame->getOutput()))->toBe('result:ok:delivered')
        ->and(trim($cancelSame->getOutput()))->toContain('SubOrderTransitionException')
        ->and(PaymentRefund::query()->where('order_id', $order->getKey())->count())->toBe(0);

    // Split order: deliver shipped subA vs cancel paid subB -> partially_cancelled, never delivered.
    $quote2 = commerceAddToCart($buyer, $productA, 1);
    $quote2 = commerceCart()->add($buyer, (int) $productB->getKey(), null, 1);
    $order2 = commercePlace($buyer, $quote2, 'deliver-cancel-split');
    $payment2 = paymentsStart($buyer, $order2, 'deliver-cancel-split-pay');
    fakeGatewayCapture($payment2);
    expect(paymentsCallback(['reference' => $payment2->reference])->result)->toBe('applied');

    $sub2A = SubOrder::query()->where('order_id', $order2->getKey())->where('seller_user_id', $supplierA->getKey())->sole();
    $sub2B = SubOrder::query()->where('order_id', $order2->getKey())->where('seller_user_id', $supplierB->getKey())->sole();
    $service->confirm($supplierA, $sub2A);
    $service->ship($supplierA, $sub2A->fresh(), 'WB-DELIV-2A');

    $startSplit = microtime(true) + 2.0;
    $deliverSplit = spawnFulfilmentRaceWorker('deliver', (int) $sub2A->getKey(), (int) $buyer->getKey(), $startSplit);
    $cancelSplit = spawnFulfilmentRaceWorker('cancel', (int) $sub2B->getKey(), (int) $admin->getKey(), $startSplit);
    $deliverSplit->wait();
    $cancelSplit->wait();

    expect(trim($deliverSplit->getOutput()))->toBe('result:ok:delivered')
        ->and(trim($cancelSplit->getOutput()))->toBe('result:ok:cancelled')
        ->and($order2->fresh()->status)->toBe(Order::STATUS_PARTIALLY_CANCELLED)
        ->and((int) PaymentRefund::query()->where('order_id', $order2->getKey())->sole()->amount)->toBe((int) $sub2B->total_amount);
});

it('produces exactly one refund and one rewards reversal when two admins cancel the same sub-order concurrently', function (): void {
    $supplier = commerceSupplier('09121520031');
    $buyer = commerceBuyer('09121520032');
    $adminA = catalogConsumer([RoleCode::Admin], '09121520033', 'مدیر اول');
    $adminB = catalogConsumer([RoleCode::Admin], '09121520034', 'مدیر دوم');
    $marketer = catalogConsumer([RoleCode::Marketer], '09121520035', 'بازاریاب دو مدیر');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $product = commerceProduct($supplier, stock: 5);
    $quote = commerceAddToCart($buyer, $product, 1);
    $order = commercePlace($buyer, $quote, 'two-admins-same');
    $payment = paymentsStart($buyer, $order, 'two-admins-same-pay');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe('applied');

    $subOrder = SubOrder::query()->where('order_id', $order->getKey())->sole();
    $startAt = microtime(true) + 2.0;

    $first = spawnFulfilmentRaceWorker('cancel', (int) $subOrder->getKey(), (int) $adminA->getKey(), $startAt);
    $second = spawnFulfilmentRaceWorker('cancel', (int) $subOrder->getKey(), (int) $adminB->getKey(), $startAt);
    $first->wait();
    $second->wait();

    $outputs = [trim($first->getOutput()), trim($second->getOutput())];
    $ok = array_values(array_filter($outputs, static fn (string $o): bool => $o === 'result:ok:cancelled'));
    $refused = array_values(array_filter($outputs, static fn (string $o): bool => str_contains($o, 'SubOrderTransitionException')));

    expect($ok)->toHaveCount(1)
        ->and($refused)->toHaveCount(1)
        ->and($subOrder->fresh()->status)->toBe(SubOrder::STATUS_CANCELLED)
        ->and(OrderStatusHistory::query()->where('sub_order_id', $subOrder->getKey())->where('to_status', SubOrder::STATUS_CANCELLED)->count())->toBe(1)
        ->and(PaymentRefund::query()->where('order_id', $order->getKey())->count())->toBe(1)
        ->and((int) PaymentRefund::query()->where('order_id', $order->getKey())->sole()->amount)->toBe((int) $subOrder->total_amount)
        ->and(commercePoints()->balanceFor($buyer))->toBe(0)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);
});

it('refunds full order total and reverses all rewards when two admins cancel two sub-orders of the same order concurrently', function (): void {
    $supplierA = commerceSupplier('09121520041');
    $supplierB = commerceSupplier('09121520042');
    $buyer = commerceBuyer('09121520043');
    $adminA = catalogConsumer([RoleCode::Admin], '09121520044', 'مدیر الف');
    $adminB = catalogConsumer([RoleCode::Admin], '09121520045', 'مدیر ب');
    $marketer = catalogConsumer([RoleCode::Marketer], '09121520046', 'بازاریاب لغو کامل');
    $buyer->forceFill(['referred_by_marketer_id' => $marketer->getKey()])->save();

    $productA = commerceProduct($supplierA, stock: 5);
    $productB = commerceProduct($supplierB, stock: 5, prices: ['consumer' => ['amount' => 500_000]]);

    commerceAddToCart($buyer, $productA, 1);
    $quote = commerceCart()->add($buyer, (int) $productB->getKey(), null, 1);
    $order = commercePlace($buyer, $quote, 'two-admins-split');
    $payment = paymentsStart($buyer, $order, 'two-admins-split-pay');
    fakeGatewayCapture($payment);
    expect(paymentsCallback(['reference' => $payment->reference])->result)->toBe('applied');

    $subA = SubOrder::query()->where('order_id', $order->getKey())->where('seller_user_id', $supplierA->getKey())->sole();
    $subB = SubOrder::query()->where('order_id', $order->getKey())->where('seller_user_id', $supplierB->getKey())->sole();

    $startAt = microtime(true) + 2.0;
    $cancelA = spawnFulfilmentRaceWorker('cancel', (int) $subA->getKey(), (int) $adminA->getKey(), $startAt);
    $cancelB = spawnFulfilmentRaceWorker('cancel', (int) $subB->getKey(), (int) $adminB->getKey(), $startAt);
    $cancelA->wait();
    $cancelB->wait();

    expect(trim($cancelA->getOutput()))->toBe('result:ok:cancelled')
        ->and(trim($cancelB->getOutput()))->toBe('result:ok:cancelled')
        ->and($order->fresh()->status)->toBe(Order::STATUS_CANCELLED)
        ->and($order->fresh()->payment_status)->toBe(Order::PAYMENT_REFUNDED)
        ->and(PaymentRefund::query()->where('order_id', $order->getKey())->count())->toBe(1)
        ->and((int) PaymentRefund::query()->where('order_id', $order->getKey())->sole()->amount)->toBe(1_500_000)
        ->and(commercePoints()->balanceFor($buyer))->toBe(0)
        ->and((int) Commission::query()->where('order_id', $order->getKey())->sum('amount'))->toBe(0);
});
