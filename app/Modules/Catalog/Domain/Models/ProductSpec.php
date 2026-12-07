<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A printed technical line («مشخصات فنی»). Presentation only: not typed, not filtered, not an
 * attribute definition (ADR-0010). Ordered explicitly so the datasheet reads the way the
 * supplier wrote it.
 *
 * @property int $id
 * @property int $product_id
 * @property string $label
 * @property string $value
 * @property int $sort_order
 */
final class ProductSpec extends Model
{
    protected $table = 'cat_product_specs';

    protected $fillable = ['product_id', 'label', 'value', 'sort_order'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
