<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\Payment;
use Illuminate\Testing\TestResponse;

/**
 * Fixtures for the week-5 panel tests: a paid order built through the real cart, checkout and
 * fake-gateway path, so every sub-order starts in the `paid` state the panels expect.
 *
 * @param  array<int, Product>  $products
 * @return array{0: Order, 1: Payment}
 */
function panelsPaidOrder(User $buyer, array $products, ?string $key = null): array
{
    $quote = null;

    foreach ($products as $index => $product) {
        if ($index === 0) {
            $quote = commerceAddToCart($buyer, $product, 1);
        } else {
            $quote = commerceCart()->add($buyer, (int) $product->getKey(), null, 1);
        }
    }

    $order = commercePlace($buyer, $quote ?? [], $key ?? 'panel-'.uniqid());
    $payment = paymentsStart($buyer, $order, 'panel-pay-'.uniqid());
    fakeGatewayCapture($payment);
    $outcome = paymentsCallback(['reference' => $payment->reference]);

    if ($outcome->result !== 'applied') {
        throw new RuntimeException('Panel fixture payment was not applied.');
    }

    return [$order->fresh(['subOrders']), $payment->fresh()];
}

/** @param array<string, mixed> $session */
function panelsGet(User $user, string $uri, array $session): TestResponse
{
    return test()->actingAs($user)->withSession($session)->get($uri);
}

/** @param array<string, mixed> $data */
function panelsPost(User $user, string $uri, array $session, array $data = []): TestResponse
{
    return test()->actingAs($user)->withSession($session)->post($uri, $data);
}

function panelsSupplierSession(): array
{
    return ['active_role_code' => 'supplier'];
}

function panelsBuyerSession(): array
{
    return ['active_role_code' => 'consumer'];
}

function panelsAdminSession(): array
{
    return [
        'active_role_code' => 'admin',
        'admin.2fa_verified' => true,
    ];
}

function panelsConfirmAndShip(User $supplier, int $subOrderId, string $waybill = 'WB-PANEL-1'): void
{
    app(FulfilmentService::class)->confirm($supplier, SubOrder::query()->findOrFail($subOrderId));
    app(FulfilmentService::class)->ship(
        $supplier,
        SubOrder::query()->findOrFail($subOrderId),
        $waybill,
    );
}
