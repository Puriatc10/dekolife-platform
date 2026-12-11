<?php

declare(strict_types=1);

namespace App\Modules\Cart\Application;

use App\Models\User;
use App\Modules\Cart\Domain\Exceptions\InvalidQuantityException;
use App\Modules\Cart\Domain\Models\Cart;
use App\Modules\Cart\Domain\Models\CartItem;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cart CRUD for a logged-in buyer.
 *
 * Every method takes the authenticated user and resolves *that user's* active cart, so a cart
 * can never be addressed by id from a request. Quantities are positive whole units (DEC-104);
 * a product must be published and its variant active; the seller's identity is copied from the
 * product, not taken from the caller.
 *
 * Nothing here reserves stock. Availability is a soft read used only for the response.
 */
final class CartService
{
    public function __construct(
        private readonly CartQuote $quote,
        private readonly StockService $stock,
    ) {}

    public function forUser(User $user): Cart
    {
        return DB::transaction(function () use ($user): Cart {
            $cart = Cart::query()
                ->where('user_id', $user->getKey())
                ->where('status', Cart::STATUS_ACTIVE)
                ->lockForUpdate()
                ->first();

            if ($cart !== null) {
                return $cart;
            }

            return Cart::query()->create([
                'public_id' => (string) Str::ulid(),
                'user_id' => $user->getKey(),
                'buyer_role_code' => $this->quote->levelFor($user)->value,
                'currency' => 'IRT',
                'status' => Cart::STATUS_ACTIVE,
                'last_activity_at' => now(),
            ]);
        });
    }

    /**
     * Add whole units of a product to the buyer's cart, merging an identical line.
     *
     * @return array<string, mixed>
     */
    public function add(User $user, int $productId, ?int $variantId, int $quantity): array
    {
        $this->assertQuantity($quantity);

        $cart = $this->forUser($user);
        $product = $this->sellableProduct($productId);
        $variant = $this->activeVariant($product, $variantId);

        DB::transaction(function () use ($cart, $product, $variant, $quantity): void {
            $line = CartItem::query()
                ->where('cart_id', $cart->getKey())
                ->where('product_id', $product->getKey())
                ->where(static function ($query) use ($variant): void {
                    $variant === null
                        ? $query->whereNull('variant_id')
                        : $query->where('variant_id', $variant->getKey());
                })
                ->lockForUpdate()
                ->first();

            if ($line === null) {
                CartItem::query()->create([
                    'cart_id' => $cart->getKey(),
                    'product_id' => $product->getKey(),
                    'variant_id' => $variant?->getKey(),
                    'seller_user_id' => $product->supplier_id,
                    'quantity' => $quantity,
                    'added_at' => now(),
                ]);

                return;
            }

            $line->forceFill([
                'quantity' => $line->quantity + $quantity,
                'updated_at' => now(),
            ])->save();
        });

        return $this->quote->refreshCart($cart->fresh(), $this->quote->levelFor($user));
    }

    /**
     * Set a line's quantity; zero removes the line.
     *
     * @return array<string, mixed>
     */
    public function updateQuantity(User $user, int $cartItemId, int $quantity): array
    {
        if ($quantity < 0) {
            throw new InvalidQuantityException;
        }

        $cart = $this->forUser($user);

        DB::transaction(function () use ($cart, $cartItemId, $quantity): void {
            $line = CartItem::query()
                ->where('cart_id', $cart->getKey())
                ->whereKey($cartItemId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($quantity === 0) {
                $line->delete();

                return;
            }

            $line->forceFill(['quantity' => $quantity, 'updated_at' => now()])->save();
        });

        return $this->quote->refreshCart($cart->fresh(), $this->quote->levelFor($user));
    }

    /** @return array<string, mixed> */
    public function remove(User $user, int $cartItemId): array
    {
        return $this->updateQuantity($user, $cartItemId, 0);
    }

    /** @return array<string, mixed> */
    public function clear(User $user): array
    {
        $cart = $this->forUser($user);

        DB::transaction(function () use ($cart): void {
            CartItem::query()->where('cart_id', $cart->getKey())->delete();
        });

        return $this->quote->refreshCart($cart->fresh(), $this->quote->levelFor($user));
    }

    /**
     * The current quote for the buyer's active cart — read-only, no holds.
     *
     * @return array<string, mixed>
     */
    public function quoteFor(User $user): array
    {
        $cart = $this->forUser($user);
        $quote = $this->quote->build($cart, $this->quote->levelFor($user));

        $availability = $this->stock->availableByProduct(array_values(array_unique(array_map(
            static fn (array $line): int => (int) $line['product_id'],
            $quote['lines'],
        ))));

        $quote['lines'] = array_map(
            static fn (array $line): array => $line + [
                'available' => $availability[(int) $line['product_id']] ?? 0,
            ],
            $quote['lines'],
        );

        return $quote;
    }

    private function assertQuantity(int $quantity): void
    {
        if ($quantity < 1) {
            throw new InvalidQuantityException;
        }
    }

    private function sellableProduct(int $productId): Product
    {
        return Product::query()->published()->whereKey($productId)->firstOrFail();
    }

    private function activeVariant(Product $product, ?int $variantId): ?ProductVariant
    {
        if ($variantId === null) {
            return null;
        }

        return ProductVariant::query()
            ->where('product_id', $product->getKey())
            ->where('is_active', true)
            ->whereKey($variantId)
            ->firstOrFail();
    }
}
