<?php

declare(strict_types=1);

namespace App\Modules\Cart\Application;

use App\Models\User;
use App\Modules\Cart\Domain\Models\Cart;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Loyalty\Application\TierDiscount;
use App\Modules\Pricing\Application\PriceResolver;
use App\Shared\Money;
use Illuminate\Support\Facades\DB;

/**
 * Builds the server-side quote a cart would be checked out at, and nothing else.
 *
 * This is the single source of the amounts and of the deterministic `quote_hash`: the cart
 * screen displays it, the checkout service re-computes it inside its transaction and compares
 * hashes (DEC-102). A client sends no amount anywhere in this flow; the only thing it may echo
 * back is the hash it last saw.
 *
 * The discount pipeline is DEC-108's, reduced to the steps the MVP actually ships: base →
 * role price → the 4 %/5 % loyalty tier. Volume, campaign, coupon, first-invoice and wallet
 * rewards are Phase 2 and are absent rather than stubbed (docs/mvp-scope.md §2).
 */
final class CartQuote
{
    public function __construct(
        private readonly PriceResolver $prices,
        private readonly PointsLedger $points,
        private readonly TierDiscount $tiers,
    ) {}

    /**
     * @return array{
     *     buyer_role_code: string,
     *     currency: string,
     *     items_count: int,
     *     subtotal_amount: int,
     *     discount_amount: int,
     *     shipping_amount: int,
     *     total_amount: int,
     *     loyalty_basis_points: int,
     *     lines: array<int, array<string, mixed>>,
     *     quote_hash: string
     * }
     */
    public function build(Cart $cart, RoleCode $level): array
    {
        $cart->loadMissing(['items.product.media', 'items.variant', 'items.seller']);

        $resolved = $this->prices->forMany(
            $cart->items->map(static fn ($item): Product => $item->product)->unique('id')->values(),
            $level,
        );

        $lines = [];
        $subtotal = Money::zero();

        foreach ($cart->items as $item) {
            $price = $resolved[(int) $item->product_id] ?? null;

            // A line whose level has no price at all is refused at checkout rather than
            // silently priced at zero; the quote shows 0 and `line_unavailable` names it.
            $unit = $price === null ? Money::zero() : $price->finalAmount;
            $lineSubtotal = $unit->multiply((int) $item->quantity);

            $subtotal = $subtotal->add($lineSubtotal);

            $cover = $item->product->relationLoaded('media') ? $item->product->primaryImage() : null;
            $coverSize = $cover === null ? [64, 64] : $cover->dimensions(64);

            $lines[] = [
                'cart_item_id' => (int) $item->getKey(),
                'product_id' => (int) $item->product_id,
                'variant_id' => $item->variant_id === null ? null : (int) $item->variant_id,
                'seller_user_id' => (int) $item->seller_user_id,
                'quantity' => (int) $item->quantity,
                'price_missing' => $price === null,
                'catalog_unit_amount' => $price === null ? 0 : $price->amount->toToman(),
                'resolved_unit_amount' => $unit->toToman(),
                'line_subtotal_amount' => $lineSubtotal->toToman(),
                'discount_percent' => $price === null ? 0 : $price->discountPercent,
                'price_role_code' => $price === null ? $level->value : $price->level->value,
                'is_price_fallback' => $price === null ? false : $price->fallback,
                'product_title' => (string) $item->product->name,
                'cover_image' => $cover === null ? null : [
                    'url' => $cover->thumbUrl(),
                    'alt' => (string) ($cover->alt ?? $item->product->name),
                    'width' => $coverSize[0],
                    'height' => $coverSize[1],
                ],
                'variant_title' => $item->variant === null ? null : $item->variant->title,
                'sku' => (string) ($item->variant === null ? $item->product->sku : $item->variant->sku),
            ];
        }

        // One tier lookup per quote, from the ledger balance — never from a request field.
        $balance = $this->points->balanceFor($cart->user);
        $band = $this->tiers->bandFor($balance);
        $basisPoints = $band === null ? 0 : $band['basis_points'];

        $discount = $basisPoints === 0 ? Money::zero() : $subtotal->percentage($basisPoints);

        $quote = [
            'buyer_role_code' => $level->value,
            'currency' => 'IRT',
            'items_count' => (int) $cart->items->sum('quantity'),
            'subtotal_amount' => $subtotal->toToman(),
            'discount_amount' => $discount->toToman(),
            'shipping_amount' => 0,
            'total_amount' => $subtotal->subtract($discount)->toToman(),
            'loyalty_basis_points' => $basisPoints,
            'lines' => $lines,
        ];

        $quote['quote_hash'] = $this->hash($quote);

        return $quote;
    }

    /**
     * Write the advisory projection onto the cart so the next screen can show it.
     *
     * @return array<string, mixed>
     */
    public function refreshCart(Cart $cart, RoleCode $level): array
    {
        $quote = $this->build($cart, $level);

        DB::transaction(function () use ($cart, $quote): void {
            $cart->forceFill([
                'buyer_role_code' => $quote['buyer_role_code'],
                'items_count' => $quote['items_count'],
                'subtotal_amount' => $quote['subtotal_amount'],
                'discount_amount' => $quote['discount_amount'],
                'shipping_amount' => $quote['shipping_amount'],
                'total_amount' => $quote['total_amount'],
                'quote_hash' => $quote['quote_hash'],
                'quoted_at' => now(),
                'last_activity_at' => now(),
            ])->save();
        });

        return $quote;
    }

    /**
     * The hash the buyer acknowledges. It covers the buyer level, every line's product,
     * variant, quantity and unit amount, and the totals — so any change that alters what the
     * buyer pays produces a different hash and forces a new acknowledgement (DEC-102).
     *
     * Stock is deliberately **not** part of the hash: a stock change that is still sufficient
     * proceeds with the acknowledged quote, while a shortage is refused by the reservation
     * service with per-line availability (ADR-0013 §4).
     *
     * @param  array<string, mixed>  $quote
     */
    private function hash(array $quote): string
    {
        $material = [
            'buyer_role_code' => $quote['buyer_role_code'],
            'currency' => $quote['currency'],
            'subtotal_amount' => $quote['subtotal_amount'],
            'discount_amount' => $quote['discount_amount'],
            'shipping_amount' => $quote['shipping_amount'],
            'total_amount' => $quote['total_amount'],
            'loyalty_basis_points' => $quote['loyalty_basis_points'],
            'lines' => array_map(static fn (array $line): array => [
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'],
                'quantity' => $line['quantity'],
                'resolved_unit_amount' => $line['resolved_unit_amount'],
            ], $quote['lines']),
        ];

        return hash('sha256', json_encode($material, JSON_THROW_ON_ERROR));
    }

    public function levelFor(User $user): RoleCode
    {
        return $user->activeRoleCode() ?? RoleCode::Consumer;
    }
}
