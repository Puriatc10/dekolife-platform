<?php

declare(strict_types=1);

namespace App\Modules\Cart\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One buyer's basket (docs/data/cart-orders-data-model.md §3).
 *
 * The money columns are an advisory projection for the cart screen. The only authoritative
 * amount is the one the checkout service re-resolves; a client can never send an amount here.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property string $buyer_role_code
 * @property string $currency
 * @property int $items_count
 * @property int $subtotal_amount
 * @property int $discount_amount
 * @property int $shipping_amount
 * @property int $total_amount
 * @property string|null $quote_hash
 * @property Carbon|null $quoted_at
 * @property string $status
 * @property Carbon $last_activity_at
 * @property Carbon|null $expires_at
 * @property int|null $converted_order_id
 * @property int $lock_version
 * @property-read Collection<int, CartItem> $items
 */
final class Cart extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_EXPIRED = 'expired';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_CONVERTED, self::STATUS_EXPIRED];

    protected $table = 'crt_carts';

    protected $fillable = [
        'public_id', 'user_id', 'buyer_role_code', 'currency', 'items_count', 'subtotal_amount',
        'discount_amount', 'shipping_amount', 'total_amount', 'quote_hash', 'quoted_at',
        'status', 'last_activity_at', 'expires_at', 'converted_order_id', 'lock_version',
    ];

    protected function casts(): array
    {
        return [
            'items_count' => 'integer',
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'shipping_amount' => 'integer',
            'total_amount' => 'integer',
            'quoted_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'expires_at' => 'datetime',
            'converted_order_id' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CartItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->user_id === (int) $user->getKey();
    }
}
