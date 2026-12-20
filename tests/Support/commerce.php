<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Cart\Application\CartService;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Orders\Application\CheckoutService;
use App\Modules\Orders\Domain\Models\Order;

/**
 * Fixtures for the week-3 commerce tests.
 *
 * They build a state the real panels could build: a supplier with a published product that has
 * a consumer price and stock, and a buyer with an active role. Nothing here writes to a table
 * the application services own.
 */
function commerceSupplier(string $mobile = '09121310001'): User
{
    return catalogSupplier($mobile, 'تأمین‌کنندهٔ هفتهٔ سوم');
}

function commerceBuyer(string $mobile = '09121310002', array $roles = [RoleCode::Consumer]): User
{
    return catalogConsumer($roles, $mobile, 'خریدار نمونه');
}

/**
 * @param  array<string, array{amount: int, discount_percent?: int}>  $prices
 */
function commerceProduct(User $supplier, int $stock = 10, array $prices = ['consumer' => ['amount' => 1_000_000]]): Product
{
    return catalogProduct($supplier, ['name' => 'کالای هفتهٔ سوم'], $prices, $stock, catalogCategory());
}

function commerceCart(): CartService
{
    return app(CartService::class);
}

function commerceCheckout(): CheckoutService
{
    return app(CheckoutService::class);
}

function commerceStock(): StockService
{
    return app(StockService::class);
}

function commercePoints(): PointsLedger
{
    return app(PointsLedger::class);
}

/** Add a line through the real cart service and return the server quote the buyer would see. */
function commerceAddToCart(User $buyer, Product $product, int $quantity): array
{
    return commerceCart()->add($buyer, (int) $product->getKey(), null, $quantity);
}

/** The delivery payload the web/API checkout form submits. */
function commerceDeliveryAddress(): array
{
    return [
        'receiver_name' => 'خریدار نمونه',
        'receiver_mobile' => '09121310002',
        'province' => 'تهران',
        'city' => 'تهران',
        'address' => 'خیابان نمونه، پلاک ۱، واحد ۲',
        'postal_code' => '1234567890',
    ];
}

/** Place an order against the quote hash the cart returned. */
function commercePlace(User $buyer, array $quote, string $idempotencyKey = 'key-1', ?array $deliveryAddress = null): Order
{
    return commerceCheckout()->place(
        $buyer,
        $idempotencyKey,
        (string) $quote['quote_hash'],
        [],
        $deliveryAddress ?? commerceDeliveryAddress(),
    );
}

function commerceRestock(Product $product, int $units): void
{
    commerceStock()->setOnHand((int) $product->getKey(), null, $units, StockMovement::REASON_RESTOCK);
}
