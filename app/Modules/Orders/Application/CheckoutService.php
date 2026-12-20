<?php

declare(strict_types=1);

namespace App\Modules\Orders\Application;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Cart\Application\CartQuote;
use App\Modules\Cart\Domain\Exceptions\UnavailableLineException;
use App\Modules\Cart\Domain\Models\Cart;
use App\Modules\Cart\Domain\Models\CartItem;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Inventory\Application\ReservationService;
use App\Modules\Inventory\Domain\Models\StockReservation;
use App\Modules\Orders\Domain\Exceptions\CheckoutConflictException;
use App\Modules\Orders\Domain\Exceptions\QuoteChangedException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderItem;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Shared\Commerce\TransactionalCommand;
use App\Shared\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Places an order: one parent, one sub-order per seller, one stock hold per line — or nothing.
 *
 * The whole command is a single transaction, and its order is the ADR-0013 §2 / ADR-0012 §6
 * lock ladder: cart row → stock rows ascending → order rows → reservations. Nothing outside the
 * database is called while it is open.
 *
 * What it refuses, and why:
 *
 * - a quote hash that no longer matches — the buyer never silently pays a new price (DEC-102);
 * - an archived product, a disabled variant or an inactive seller — the line is unavailable
 *   and the whole cart is refused, never partially placed (ADR-0013 §4);
 * - any short stock row — the reservation service rolls the transaction back, so a supplier's
 *   failed group cannot strand another supplier's hold.
 *
 * It does not touch payments: week 3 ends at `awaiting_payment` with a 20-minute hold.
 */
final class CheckoutService
{
    /** Client-supplied money fields that must never influence the order. */
    private const FORBIDDEN_AMOUNT_FIELDS = [
        'price', 'unit_price', 'unit_amount', 'amount', 'total', 'total_amount',
        'subtotal', 'subtotal_amount', 'discount', 'discount_amount', 'shipping_amount',
        'grand_total', 'grand_total_amount',
    ];

    /** @var array<int, string> Delivery address fields collected on checkout and snapshotted on the order. */
    public const DELIVERY_FIELDS = [
        'receiver_name', 'receiver_mobile', 'province', 'city', 'address', 'postal_code',
    ];

    /** @return array<string, array<int, string>> */
    public static function deliveryRules(): array
    {
        return [
            'receiver_name' => ['required', 'string', 'max:160'],
            'receiver_mobile' => ['required', 'string', 'max:32'],
            'province' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:1000'],
            'postal_code' => ['required', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public static function deliveryMessages(): array
    {
        return [
            'receiver_name.required' => 'نام گیرنده را وارد کنید.',
            'receiver_mobile.required' => 'شماره موبایل گیرنده را وارد کنید.',
            'province.required' => 'استان را وارد کنید.',
            'city.required' => 'شهر را وارد کنید.',
            'address.required' => 'نشانی تحویل را وارد کنید.',
            'postal_code.required' => 'کد پستی را وارد کنید.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function deliverySnapshot(array $data): array
    {
        $snapshot = [];

        foreach (self::DELIVERY_FIELDS as $field) {
            $snapshot[$field] = trim((string) ($data[$field] ?? ''));
        }

        return $snapshot;
    }

    public function __construct(
        private readonly CartQuote $quote,
        private readonly ReservationService $reservations,
        private readonly AuditLogger $audit,
        private readonly TransactionalCommand $commands,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  the raw request body, inspected only for tampering
     * @param  array<string, mixed>|null  $deliveryAddress  write-once snapshot stored on the order
     */
    public function place(User $buyer, string $idempotencyKey, string $acknowledgedQuoteHash, array $payload = [], ?array $deliveryAddress = null): Order
    {
        $this->assertNoClientAmounts($payload);

        if ($deliveryAddress === null) {
            $candidate = array_intersect_key($payload, array_flip(self::DELIVERY_FIELDS));

            if (count($candidate) === count(self::DELIVERY_FIELDS)) {
                $deliveryAddress = self::deliverySnapshot($candidate);
            }
        }

        $deliveryAddress = $deliveryAddress === null ? null : self::deliverySnapshot($deliveryAddress);

        $level = $this->quote->levelFor($buyer);

        // A replay with the same key returns the order that already exists. This pre-check is
        // only an optimisation; the authoritative re-check is taken under the cart lock below,
        // where two concurrent replays have serialised and the first one's order is visible.
        $existing = Order::query()
            ->where('buyer_user_id', $buyer->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return $this->commands->run(function () use ($buyer, $idempotencyKey, $acknowledgedQuoteHash, $level, $deliveryAddress): Order {
                // The lock ladder starts at the cart row (ADR-0013 §2 step 1), so the replay
                // check comes after it — taking an `ord_orders` gap lock first would invert
                // against a concurrent insert and deadlock two clicks of the same buyer.
                $cart = Cart::query()
                    ->where('user_id', $buyer->getKey())
                    ->where('status', Cart::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->first();

                // Re-check under the lock: a double-click whose second request was already in
                // flight when the first committed must answer with the first order, not a 409.
                $alreadyPlaced = Order::query()
                    ->where('buyer_user_id', $buyer->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($alreadyPlaced !== null) {
                    return $alreadyPlaced;
                }

                if ($cart === null || $cart->items()->count() === 0) {
                    throw new CheckoutConflictException(
                        'سبد خرید فعالی برای ثبت سفارش وجود ندارد.',
                        'cart_not_active',
                    );
                }

                $cart->load(['items.product', 'items.variant', 'items.seller']);

                $quote = $this->quote->build($cart, $level);

                if (! hash_equals($quote['quote_hash'], $acknowledgedQuoteHash)) {
                    throw new QuoteChangedException(
                        ['quote_hash' => $acknowledgedQuoteHash, 'total_amount' => $cart->total_amount],
                        $quote,
                    );
                }

                $this->assertLinesSellable($cart, $quote);

                $now = now();
                $expiresAt = $now->copy()->addMinutes((int) config('inventory.reservation.hold_minutes', 20));

                $order = Order::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'order_number' => $this->orderNumber($now),
                    'cart_id' => $cart->getKey(),
                    'buyer_user_id' => $buyer->getKey(),
                    'buyer_role_code' => $level->value,
                    'idempotency_key' => $idempotencyKey,
                    'quote_hash' => $quote['quote_hash'],
                    'status' => Order::STATUS_AWAITING_PAYMENT,
                    'payment_status' => Order::PAYMENT_UNPAID,
                    'fulfilment_status' => Order::FULFILMENT_UNFULFILLED,
                    'currency' => 'IRT',
                    'items_subtotal_amount' => $quote['subtotal_amount'],
                    'promotion_discount_amount' => 0,
                    'coupon_discount_amount' => 0,
                    'loyalty_discount_amount' => $quote['discount_amount'],
                    'shipping_total_amount' => $quote['shipping_amount'],
                    'tax_total_amount' => 0,
                    'grand_total_amount' => $quote['total_amount'],
                    'address_snapshot_json' => $deliveryAddress,
                    'placed_at' => $now,
                    'expires_at' => $expiresAt,
                ]);

                $subOrders = $this->createSubOrders($order, $cart);
                $reservationLines = $this->createItems($order, $subOrders, $quote, $now);

                // The tier discount is allocated once, across the lines, after every sub-order and
                // item exists — never once per sub-order and never again at capture.
                $this->allocateLoyaltyDiscount($order, $reservationLines, $quote);

                $this->reservations->reserveForCheckout($order, $reservationLines, $expiresAt);

                OrderStatusHistory::query()->create([
                    'order_id' => $order->getKey(),
                    'from_status' => null,
                    'to_status' => Order::STATUS_AWAITING_PAYMENT,
                    'actor_type' => OrderStatusHistory::ACTOR_BUYER,
                    'actor_id' => $buyer->getKey(),
                    'reason_code' => 'checkout_placed',
                    'transition_key' => 'order:'.$order->getKey().':placed',
                    'to_lock_version' => $order->lock_version,
                    'occurred_at' => $now,
                ]);

                $cart->forceFill([
                    'status' => Cart::STATUS_CONVERTED,
                    'converted_order_id' => $order->getKey(),
                    'last_activity_at' => $now,
                    'lock_version' => $cart->lock_version + 1,
                ])->save();

                $this->audit->log('orders.checkout.placed', [
                    'order_number' => $order->order_number,
                    'grand_total_amount' => $order->grand_total_amount,
                    'loyalty_discount_amount' => $order->loyalty_discount_amount,
                    'sub_orders' => count($subOrders),
                ], $order);

                return $order->fresh(['subOrders', 'items']);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two requests with the same key still managed to reach the insert (the cart lock
            // did not serialise them): the unique `(buyer_user_id, idempotency_key)` index is
            // the final guard, and the loser must answer with the winner's order.
            $winner = Order::query()
                ->where('buyer_user_id', $buyer->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($winner !== null) {
                return $winner;
            }

            throw $e;
        }
    }

    /**
     * Cancel an unpaid order and release every hold (O-03, ADR-0013 §6).
     *
     * A terminal order is left untouched, so a buyer cancel racing the expiry job cannot
     * release the same units twice.
     */
    public function cancel(User $buyer, Order $order): Order
    {
        if (! $order->isOwnedBy($buyer)) {
            abort(404);
        }

        return $this->commands->run(function () use ($order): Order {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isAwaitingPayment()) {
                throw new CheckoutConflictException(
                    'فقط سفارش در انتظار پرداخت قابل لغو است.',
                    'order_not_cancellable',
                    ['status' => $locked->status],
                );
            }

            $this->reservations->releaseForOrder($locked, StockReservation::RELEASE_CANCELLED);

            $now = now();

            $locked->forceFill([
                'status' => Order::STATUS_CANCELLED,
                'cancelled_at' => $now,
                'lock_version' => $locked->lock_version + 1,
            ])->save();

            SubOrder::query()
                ->where('order_id', $locked->getKey())
                ->where('status', SubOrder::STATUS_AWAITING_PAYMENT)
                ->update(['status' => SubOrder::STATUS_CANCELLED, 'cancelled_at' => $now]);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->getKey(),
                'from_status' => Order::STATUS_AWAITING_PAYMENT,
                'to_status' => Order::STATUS_CANCELLED,
                'actor_type' => OrderStatusHistory::ACTOR_BUYER,
                'actor_id' => $locked->buyer_user_id,
                'reason_code' => 'buyer_cancelled',
                'transition_key' => 'order:'.$locked->getKey().':cancelled',
                'from_lock_version' => $locked->lock_version - 1,
                'to_lock_version' => $locked->lock_version,
                'occurred_at' => $now,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertNoClientAmounts(array $payload): void
    {
        $found = [];

        foreach (self::FORBIDDEN_AMOUNT_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                $found[] = $field;
            }
        }

        if ($found === []) {
            return;
        }

        // DEC-102 §3: the amount is *ignored* and the attempt is logged as tampering. Refusing
        // the whole checkout would turn a tampered request into a denial of service against a
        // legitimate buyer; the order is created at the server's own numbers regardless.
        $this->audit->log('orders.checkout.client_amount_ignored', ['fields' => $found]);
    }

    /**
     * Archived product, disabled variant, inactive seller or a line with no resolvable price:
     * the line cannot be sold at all.
     *
     * @param  array<string, mixed>  $quote
     */
    private function assertLinesSellable(Cart $cart, array $quote): void
    {
        $unavailable = [];
        $unpriced = [];

        /** @var array<int, array<string, mixed>> $quoteLines */
        $quoteLines = $quote['lines'];

        foreach ($quoteLines as $line) {
            if (($line['price_missing'] ?? false) === true) {
                $unpriced[(int) $line['cart_item_id']] = true;
            }
        }

        foreach ($cart->items as $item) {
            $product = $item->product;
            $variant = $item->variant;
            $seller = $item->seller;

            $reason = match (true) {
                isset($unpriced[(int) $item->getKey()]) => 'price_unavailable',
                ! $product->isPublished() => 'product_archived',
                $variant !== null && ! $variant->is_active => 'variant_disabled',
                $seller === null || ! $seller->is_active => 'seller_unavailable',
                default => null,
            };

            if ($reason !== null) {
                $unavailable[] = [
                    'cart_item_id' => (int) $item->getKey(),
                    'product_id' => (int) $item->product_id,
                    'variant_id' => $item->variant_id === null ? null : (int) $item->variant_id,
                    'reason' => $reason,
                ];
            }
        }

        if ($unavailable !== []) {
            throw new UnavailableLineException($unavailable);
        }
    }

    /** @return array<int, SubOrder> keyed by seller user id */
    private function createSubOrders(Order $order, Cart $cart): array
    {
        $subOrders = [];

        foreach ($cart->items->groupBy('seller_user_id') as $sellerId => $lines) {
            /** @var CartItem $first */
            $first = $lines->first();
            $seller = $first->seller;

            // The seller's role is snapshotted from their first held role, not from the
            // session: the seller's active role in *this* request is irrelevant to the order.
            $sellerRole = $seller === null
                ? RoleCode::Supplier
                : ($seller->roles->firstWhere('code', RoleCode::Supplier->value) !== null
                    ? RoleCode::Supplier
                    : ($seller->roles->first()?->asCode() ?? RoleCode::Supplier));

            // Money is settled after the items exist, by settleSubOrders().
            $subOrders[(int) $sellerId] = SubOrder::query()->create([
                'public_id' => (string) Str::ulid(),
                'sub_order_number' => $order->order_number.'-S'.(count($subOrders) + 1),
                'order_id' => $order->getKey(),
                'seller_user_id' => (int) $sellerId,
                'seller_role_code' => $sellerRole->value,
                'seller_name_snapshot' => (string) ($seller === null ? '' : $seller->name),
                'status' => SubOrder::STATUS_AWAITING_PAYMENT,
                'currency' => 'IRT',
                'goods_subtotal_amount' => 0,
                'total_amount' => 0,
            ]);
        }

        return $subOrders;
    }

    /**
     * @param  array<int, SubOrder>  $subOrders
     * @param  array<string, mixed>  $quote
     * @return array<int, array{order_item: OrderItem, product_id: int, variant_id: int|null, quantity: int}>
     */
    private function createItems(Order $order, array $subOrders, array $quote, Carbon $now): array
    {
        $lines = [];

        foreach ($quote['lines'] as $line) {
            $subOrder = $subOrders[(int) $line['seller_user_id']];
            $product = Product::query()->whereKey($line['product_id'])->firstOrFail();
            $variantId = $line['variant_id'] === null ? null : (int) $line['variant_id'];

            $item = OrderItem::query()->create([
                'order_id' => $order->getKey(),
                'sub_order_id' => $subOrder->getKey(),
                'product_id' => (int) $line['product_id'],
                'variant_id' => $variantId,
                'seller_user_id' => (int) $line['seller_user_id'],
                'product_title_snapshot' => (string) $line['product_title'],
                'variant_title_snapshot' => $line['variant_title'],
                'sku_snapshot' => (string) $line['sku'],
                'quantity' => (int) $line['quantity'],
                'price_role_code' => (string) $line['price_role_code'],
                'is_price_fallback' => (bool) $line['is_price_fallback'],
                'currency' => 'IRT',
                'catalog_unit_amount' => (int) $line['catalog_unit_amount'],
                'resolved_unit_amount' => (int) $line['resolved_unit_amount'],
                'line_subtotal_amount' => (int) $line['line_subtotal_amount'],
                'line_total_amount' => (int) $line['line_subtotal_amount'],
                'price_snapshot_json' => [
                    'resolved_at' => $now->toIso8601String(),
                    'source' => 'pri_product_prices',
                    'role_code' => (string) $line['price_role_code'],
                    'fallback' => (bool) $line['is_price_fallback'],
                    'catalog_unit_amount' => (int) $line['catalog_unit_amount'],
                    'discount_basis_points' => (int) $line['discount_percent'] * 100,
                    'resolved_unit_amount' => (int) $line['resolved_unit_amount'],
                    'quote_hash' => (string) $quote['quote_hash'],
                    'applied_rules' => [
                        ['sequence' => 10, 'type' => 'role_price', 'rule_id' => null, 'version' => 1, 'delta_amount' => 0],
                    ],
                ],
                'resolved_at' => $now,
                'created_at' => $now,
            ]);

            $lines[] = [
                'order_item' => $item,
                'product_id' => (int) $line['product_id'],
                'variant_id' => $variantId,
                'quantity' => (int) $line['quantity'],
                'sub_order_id' => (int) $subOrder->getKey(),
            ];
        }

        return $lines;
    }

    /**
     * Allocate the already-computed tier discount across the lines, once.
     *
     * DEC-108 caps the total at the goods subtotal and forbids a negative line; the data model's
     * rounding rule gives the residual (at most n−1 Toman) to the largest line, so the line
     * allocations sum to the parent discount exactly.
     *
     * @param  array<int, array{order_item: OrderItem, product_id: int, variant_id: int|null, quantity: int}>  $lines
     * @param  array<string, mixed>  $quote
     */
    private function allocateLoyaltyDiscount(Order $order, array $lines, array $quote): void
    {
        $discount = Money::fromToman((int) $quote['discount_amount']);

        if ($discount->isZero()) {
            $this->settleSubOrders($order);

            return;
        }

        $basisPoints = (int) $quote['loyalty_basis_points'];
        $largest = null;
        $allocated = 0;

        foreach ($lines as $line) {
            $item = $line['order_item'];
            $share = Money::fromToman($item->line_subtotal_amount)->percentage($basisPoints)->toToman();
            $share = min($share, $item->line_subtotal_amount);

            $item->forceFill([
                'loyalty_discount_amount' => $share,
                'line_total_amount' => $item->line_subtotal_amount - $share,
            ])->save();

            $allocated += $share;

            if ($largest === null || $item->line_subtotal_amount > $largest->line_subtotal_amount) {
                $largest = $item;
            }
        }

        // Residual goes to the largest line so the allocations sum exactly to the parent total.
        $residual = $discount->toToman() - $allocated;

        if ($residual !== 0 && $largest !== null) {
            $largest->forceFill([
                'loyalty_discount_amount' => $largest->loyalty_discount_amount + $residual,
                'line_total_amount' => $largest->line_total_amount - $residual,
            ])->save();
        }

        $this->settleSubOrders($order);
    }

    /** Roll the item amounts up into each sub-order, so the children sum to the parent. */
    private function settleSubOrders(Order $order): void
    {
        foreach (SubOrder::query()->where('order_id', $order->getKey())->orderBy('id')->get() as $subOrder) {
            $items = OrderItem::query()->where('sub_order_id', $subOrder->getKey())->get();

            $goods = (int) $items->sum('line_subtotal_amount');
            $loyalty = (int) $items->sum('loyalty_discount_amount');

            $subOrder->forceFill([
                'goods_subtotal_amount' => $goods,
                'loyalty_discount_amount' => $loyalty,
                'total_amount' => $goods - $loyalty,
            ])->save();
        }
    }

    private function orderNumber(Carbon $now): string
    {
        return 'DK-'.$now->format('YmdHis').'-'.Str::upper(Str::random(6));
    }
}
