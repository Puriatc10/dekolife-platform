<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One gallery item — image or video (REQ-CAT-013). A video must carry a poster, so the gallery
 * has something to paint before the player loads; the form enforces it, the column documents
 * the rule.
 *
 * @property int $id
 * @property int $product_id
 * @property string $type
 * @property string $url
 * @property string|null $poster_url
 * @property string|null $alt
 * @property int $sort_order
 */
final class ProductMedia extends Model
{
    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    protected $table = 'cat_product_media';

    protected $fillable = ['product_id', 'type', 'url', 'poster_url', 'alt', 'sort_order'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isVideo(): bool
    {
        return $this->type === self::TYPE_VIDEO;
    }
}
