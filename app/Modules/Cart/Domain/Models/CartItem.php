<?php

declare(strict_types=1);

namespace App\Modules\Cart\Domain\Models;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a cart. `display_unit_amount` and both snapshots are advisory — they may be
 * stale the moment a price or a stock balance changes, which is why checkout re-quotes.
 *
 * @property int $id
 * @property int $cart_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $seller_user_id
 * @property int $quantity
 * @property int $display_unit_amount
 * @property array<string, mixed>|null $price_snapshot_json
 * @property array<string, mixed>|null $availability_snapshot_json
 * @property Carbon $added_at
 * @property-read Product $product
 * @property-read ProductVariant|null $variant
 */
final class CartItem extends Model
{
    protected $table = 'crt_cart_items';

    public $timestamps = false;

    protected $fillable = [
        'cart_id', 'product_id', 'variant_id', 'seller_user_id', 'quantity',
        'display_unit_amount', 'price_snapshot_json', 'availability_snapshot_json',
        'added_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'display_unit_amount' => 'integer',
            'price_snapshot_json' => 'array',
            'availability_snapshot_json' => 'array',
            'added_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }
}
