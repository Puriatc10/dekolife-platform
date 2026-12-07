<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Domain\Models;

use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The price of one product for one user level (پیوست ۷ بند ۴, ADR-0011).
 *
 * `amount` is integer Toman (ADR-0004). `discount_percent` is whole percent, applied by the
 * resolver through `Money::percentage()` so the page, the JSON payload and the "discounted"
 * filter all agree on the same rounding.
 *
 * @property int $id
 * @property int $product_id
 * @property string $role_code
 * @property int $amount
 * @property int $discount_percent
 */
final class ProductPrice extends Model
{
    protected $table = 'pri_product_prices';

    protected $fillable = ['product_id', 'role_code', 'amount', 'discount_percent'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'discount_percent' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
