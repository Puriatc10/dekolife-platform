<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A size/colour/spec variant of a product. Stock is tracked per variant in the Inventory
 * module; a product without variants keeps its stock on the product-level row (variant null).
 *
 * @property int $id
 * @property int $product_id
 * @property string $sku
 * @property string $title
 * @property bool $is_active
 */
final class ProductVariant extends Model
{
    protected $table = 'cat_product_variants';

    protected $fillable = ['product_id', 'sku', 'title', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
