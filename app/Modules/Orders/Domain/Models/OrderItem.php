<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Models;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a sub-order, with its commercial evidence frozen at placement.
 *
 * `product_title_snapshot`, `sku_snapshot`, `resolved_unit_amount` and `price_snapshot_json`
 * are write-once. Editing or deleting a `pri_product_prices` row, a promotion or a catalogue
 * title afterwards never changes this row, so an invoice can be reprinted byte-identically.
 *
 * @property int $id
 * @property int $order_id
 * @property int $sub_order_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $seller_user_id
 * @property string $product_title_snapshot
 * @property string|null $variant_title_snapshot
 * @property string $sku_snapshot
 * @property int $quantity
 * @property int|null $source_price_id
 * @property string $price_role_code
 * @property bool $is_price_fallback
 * @property int $catalog_unit_amount
 * @property int $resolved_unit_amount
 * @property int $line_subtotal_amount
 * @property int $promotion_discount_amount
 * @property int $coupon_discount_amount
 * @property int $loyalty_discount_amount
 * @property int $line_total_amount
 * @property array<string, mixed> $price_snapshot_json
 * @property Carbon $resolved_at
 */
final class OrderItem extends Model
{
    protected $table = 'ord_order_items';

    public $timestamps = false;

    protected $fillable = [
        'order_id', 'sub_order_id', 'product_id', 'variant_id', 'seller_user_id',
        'product_title_snapshot', 'variant_title_snapshot', 'sku_snapshot',
        'unit_label_snapshot', 'attributes_snapshot_json', 'quantity', 'source_price_id',
        'price_role_code', 'is_price_fallback', 'currency', 'catalog_unit_amount',
        'resolved_unit_amount', 'line_subtotal_amount', 'promotion_discount_amount',
        'coupon_discount_amount', 'loyalty_discount_amount', 'line_total_amount', 'tax_amount',
        'price_snapshot_json', 'resolved_at', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'source_price_id' => 'integer',
            'is_price_fallback' => 'boolean',
            'catalog_unit_amount' => 'integer',
            'resolved_unit_amount' => 'integer',
            'line_subtotal_amount' => 'integer',
            'promotion_discount_amount' => 'integer',
            'coupon_discount_amount' => 'integer',
            'loyalty_discount_amount' => 'integer',
            'line_total_amount' => 'integer',
            'tax_amount' => 'integer',
            'price_snapshot_json' => 'array',
            'attributes_snapshot_json' => 'array',
            'resolved_at' => 'datetime',
            'created_at' => 'datetime',
        ];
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
