<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Models;

use App\Models\User;
use App\Modules\Cart\Domain\Models\Cart;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The parent order: one checkout, one buyer, one total (ADR-0005, ADR-0012 §1).
 *
 * `status` is a projection of the children and is never written directly by a controller;
 * `payment_status` and `fulfilment_status` are separate projections of payment and shipping
 * facts. Week 3 only creates `awaiting_payment` orders and moves them to `cancelled`/`expired`;
 * `paid` arrives with the gateway slice.
 *
 * @property int $id
 * @property string $public_id
 * @property string $order_number
 * @property int $cart_id
 * @property int $buyer_user_id
 * @property string $buyer_role_code
 * @property string $idempotency_key
 * @property string $quote_hash
 * @property string $status
 * @property string $payment_status
 * @property string $fulfilment_status
 * @property int $lock_version
 * @property string $currency
 * @property int $items_subtotal_amount
 * @property int $promotion_discount_amount
 * @property int $coupon_discount_amount
 * @property int $loyalty_discount_amount
 * @property int $shipping_total_amount
 * @property int $tax_total_amount
 * @property int $grand_total_amount
 * @property int $paid_amount
 * @property int $refunded_amount
 * @property int $wallet_applied_amount
 * @property array<string, string>|null $address_snapshot_json
 * @property Carbon $placed_at
 * @property Carbon $expires_at
 * @property Carbon|null $cancelled_at
 * @property-read Collection<int, SubOrder> $subOrders
 * @property-read Collection<int, OrderItem> $items
 */
final class Order extends Model
{
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PARTIALLY_CANCELLED = 'partially_cancelled';

    public const STATUS_PARTIALLY_SHIPPED = 'partially_shipped';

    public const STATUS_SHIPPED = 'shipped';

    public const STATUS_PARTIALLY_DELIVERED = 'partially_delivered';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    /** @var array<int, string> The ADR-0012 §1 initial parent values. */
    public const STATUSES = [
        self::STATUS_AWAITING_PAYMENT, self::STATUS_PAID, 'processing', 'partially_cancelled',
        'partially_shipped', 'shipped', 'partially_delivered', 'delivered', 'completed',
        self::STATUS_CANCELLED, self::STATUS_EXPIRED,
    ];

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PAID = 'paid';

    public const PAYMENT_PARTIALLY_REFUNDED = 'partially_refunded';

    public const PAYMENT_REFUNDED = 'refunded';

    public const FULFILMENT_UNFULFILLED = 'unfulfilled';

    protected $table = 'ord_orders';

    protected $fillable = [
        'public_id', 'order_number', 'cart_id', 'buyer_user_id', 'buyer_role_code',
        'idempotency_key', 'quote_hash', 'status', 'payment_status', 'fulfilment_status',
        'lock_version', 'currency', 'items_subtotal_amount', 'promotion_discount_amount',
        'coupon_discount_amount', 'loyalty_discount_amount', 'shipping_total_amount',
        'tax_total_amount', 'grand_total_amount', 'paid_amount', 'refunded_amount',
        'wallet_applied_amount', 'deposit_amount', 'balance_due_amount', 'address_snapshot_json',
        'placed_at', 'expires_at', 'paid_at', 'completed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'lock_version' => 'integer',
            'items_subtotal_amount' => 'integer',
            'promotion_discount_amount' => 'integer',
            'coupon_discount_amount' => 'integer',
            'loyalty_discount_amount' => 'integer',
            'shipping_total_amount' => 'integer',
            'tax_total_amount' => 'integer',
            'grand_total_amount' => 'integer',
            'paid_amount' => 'integer',
            'refunded_amount' => 'integer',
            'wallet_applied_amount' => 'integer',
            'deposit_amount' => 'integer',
            'balance_due_amount' => 'integer',
            'address_snapshot_json' => 'array',
            'placed_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** @return HasMany<SubOrder, $this> */
    public function subOrders(): HasMany
    {
        return $this->hasMany(SubOrder::class)->orderBy('id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->buyer_user_id === (int) $user->getKey();
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === self::STATUS_AWAITING_PAYMENT;
    }

    public function effectiveRefundedAmount(): int
    {
        if ((int) $this->refunded_amount > 0) {
            return (int) $this->refunded_amount;
        }

        return $this->payment_status === self::PAYMENT_REFUNDED ? (int) $this->paid_amount : 0;
    }
}
