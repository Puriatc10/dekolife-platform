<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One seller's part of a parent order. `UNIQUE(order_id, seller_user_id)` in the schema is what
 * guarantees exactly one child per seller per checkout.
 *
 * @property int $id
 * @property string $public_id
 * @property string $sub_order_number
 * @property int $order_id
 * @property int $seller_user_id
 * @property string $seller_role_code
 * @property string $seller_name_snapshot
 * @property string $status
 * @property int $lock_version
 * @property int $goods_subtotal_amount
 * @property int $loyalty_discount_amount
 * @property int $total_amount
 * @property Carbon|null $cancelled_at
 * @property-read Collection<int, OrderItem> $items
 */
final class SubOrder extends Model
{
    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    public const STATUS_AWAITING_CONFIRMATION = 'awaiting_confirmation';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    /** @var array<int, string> The ADR-0012 §1 initial sub-order values. */
    public const STATUSES = [
        self::STATUS_AWAITING_PAYMENT, self::STATUS_AWAITING_CONFIRMATION, 'confirmed',
        'preparing', 'ready_to_ship', 'shipped', 'delivered', 'completed',
        self::STATUS_CANCELLED, self::STATUS_EXPIRED,
    ];

    protected $table = 'ord_sub_orders';

    protected $fillable = [
        'public_id', 'sub_order_number', 'order_id', 'seller_user_id', 'seller_role_code',
        'seller_name_snapshot', 'status', 'lock_version', 'currency', 'goods_subtotal_amount',
        'promotion_discount_amount', 'coupon_discount_amount', 'loyalty_discount_amount',
        'shipping_amount', 'tax_amount', 'total_amount', 'accept_deadline_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'lock_version' => 'integer',
            'goods_subtotal_amount' => 'integer',
            'promotion_discount_amount' => 'integer',
            'coupon_discount_amount' => 'integer',
            'loyalty_discount_amount' => 'integer',
            'shipping_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'accept_deadline_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }
}
