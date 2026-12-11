<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Models;

use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderItem;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One hold of whole units on one stock row for one order item (ADR-0013 §1).
 *
 * `held` is the only status that counts towards `stk_stock_items.reserved`; `committed`,
 * `released` and `expired` are terminal and mutually exclusive, so a reservation can reach each
 * of them at most once.
 *
 * @property int $id
 * @property int $stock_item_id
 * @property int $order_id
 * @property int $sub_order_id
 * @property int $order_item_id
 * @property int $quantity
 * @property string $status
 * @property Carbon $expires_at
 * @property Carbon $reserved_at
 * @property Carbon|null $committed_at
 * @property Carbon|null $released_at
 * @property string|null $release_reason_code
 * @property string $idempotency_key
 */
final class StockReservation extends Model
{
    public const STATUS_HELD = 'held';

    public const STATUS_COMMITTED = 'committed';

    public const STATUS_RELEASED = 'released';

    public const STATUS_EXPIRED = 'expired';

    /** @var array<int, string> */
    public const STATUSES = [
        self::STATUS_HELD, self::STATUS_COMMITTED, self::STATUS_RELEASED, self::STATUS_EXPIRED,
    ];

    public const RELEASE_CANCELLED = 'cancelled';

    public const RELEASE_EXPIRED = 'expired';

    protected $table = 'stk_stock_reservations';

    public $timestamps = false;

    protected $fillable = [
        'stock_item_id', 'order_id', 'sub_order_id', 'order_item_id', 'quantity', 'status',
        'expires_at', 'reserved_at', 'committed_at', 'released_at', 'release_reason_code',
        'idempotency_key', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'expires_at' => 'datetime',
            'reserved_at' => 'datetime',
            'committed_at' => 'datetime',
            'released_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<SubOrder, $this> */
    public function subOrder(): BelongsTo
    {
        return $this->belongsTo(SubOrder::class);
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function isHeld(): bool
    {
        return $this->status === self::STATUS_HELD;
    }
}
