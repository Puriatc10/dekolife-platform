<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One gallery item — image or video (REQ-CAT-013). A video must carry a poster, so the gallery
 * has something to paint before the player loads; the form enforces it, the column documents
 * the rule.
 *
 * Uploaded images carry storage paths (`path`, `thumb_path`, `medium_path`) and a pixel size;
 * rows that point at a URL (videos, seeded demo images) leave them null and render `url`.
 *
 * @property int $id
 * @property int $product_id
 * @property string $type
 * @property string $url
 * @property string|null $path
 * @property string|null $thumb_path
 * @property string|null $medium_path
 * @property int|null $width
 * @property int|null $height
 * @property string|null $poster_url
 * @property string|null $alt
 * @property int $sort_order
 * @property bool $is_cover
 */
final class ProductMedia extends Model
{
    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    protected $table = 'cat_product_media';

    protected $fillable = [
        'product_id', 'type', 'url', 'path', 'thumb_path', 'medium_path',
        'width', 'height', 'poster_url', 'alt', 'sort_order', 'is_cover',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'is_cover' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isVideo(): bool
    {
        return $this->type === self::TYPE_VIDEO;
    }

    public function isUploaded(): bool
    {
        return $this->type === self::TYPE_IMAGE && $this->path !== null && $this->path !== '';
    }

    public function fullUrl(): string
    {
        if ($this->isUploaded()) {
            return Storage::disk(self::disk())->url((string) $this->path);
        }

        return $this->url;
    }

    public function thumbUrl(): string
    {
        if ($this->isUploaded() && $this->thumb_path !== null && $this->thumb_path !== '') {
            return Storage::disk(self::disk())->url((string) $this->thumb_path);
        }

        return $this->fullUrl();
    }

    public function mediumUrl(): string
    {
        if ($this->isUploaded() && $this->medium_path !== null && $this->medium_path !== '') {
            return Storage::disk(self::disk())->url((string) $this->medium_path);
        }

        return $this->fullUrl();
    }

    /**
     * Width/height for the <img> attributes. Seeded SVG demo images have no stored pixel
     * size; the square box they were authored for is used instead.
     *
     * @return array{0: int, 1: int}
     */
    public function dimensions(int $fallback = 320): array
    {
        return [
            $this->width !== null && $this->width > 0 ? (int) $this->width : $fallback,
            $this->height !== null && $this->height > 0 ? (int) $this->height : $fallback,
        ];
    }

    public static function disk(): string
    {
        return 'public';
    }
}
