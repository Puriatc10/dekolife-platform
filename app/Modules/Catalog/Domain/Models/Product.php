<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use App\Models\User;
use App\Modules\Catalog\Application\ProductImageService;
use App\Shared\PersianText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A sellable product (پیوست ۷ بند ۴, پیوست ۲ بند ۴).
 *
 * Ownership is `supplier_id`: the supplier panel resolves products *by owner* in the route or
 * controller, never by id alone, so another supplier's product is a 404 (REQ-STK-002
 * acceptance 2). Prices live in the Pricing module (`pri_product_prices`, ADR-0011) and stock
 * in the Inventory module; this model deliberately has no price relation — a product loaded for
 * a consumer must never carry partner amounts.
 *
 * @property int $id
 * @property int $supplier_id
 * @property int $category_id
 * @property int|null $brand_id
 * @property string $sku
 * @property string $slug
 * @property string $name
 * @property string|null $short_description
 * @property string|null $search_text
 * @property string|null $description
 * @property string $status
 * @property Carbon|null $published_at
 * @property string $rating_avg
 * @property int $rating_count
 * @property-read User $supplier
 * @property-read Category $category
 * @property-read Brand|null $brand
 * @property-read Collection<int, ProductMedia> $media
 * @property-read Collection<int, ProductSpec> $specs
 * @property-read Collection<int, ProductVariant> $variants
 * @property-read Collection<int, AttributeValue> $attributeValues
 */
final class Product extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    /** @var array<int, string> */
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED];

    protected $table = 'cat_products';

    protected $fillable = [
        'supplier_id', 'category_id', 'brand_id', 'sku', 'slug', 'name',
        'short_description', 'description', 'status', 'published_at',
        'rating_avg', 'rating_count',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'rating_avg' => 'float',
            'rating_count' => 'integer',
        ];
    }

    /**
     * The search index is derived state: every write path (supplier form, admin form, CSV
     * import) goes through the model, so folding the text here is enough to keep
     * `search_text` in step with the name and description it was built from.
     *
     * Brand and category names are deliberately not part of the index: they live on other
     * rows, so folding them in would turn every rename into a reindex of the catalogue.
     */
    protected static function booted(): void
    {
        self::saving(static function (Product $product): void {
            $product->search_text = PersianText::normalize(implode(' ', array_filter([
                (string) ($product->name ?? ''),
                (string) ($product->short_description ?? ''),
                (string) ($product->sku ?? ''),
            ])));
        });

        // A hard delete (never the archive path, which keeps the files for an un-archive)
        // must not leave the gallery files behind on disk.
        self::deleting(static function (Product $product): void {
            app(ProductImageService::class)->deleteFilesForProduct($product);
        });
    }

    /** @return BelongsTo<User, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasMany<ProductMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(ProductMedia::class)->orderBy('sort_order');
    }

    /** @return HasMany<ProductSpec, $this> */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductSpec::class)->orderBy('sort_order');
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /** @return HasMany<AttributeValue, $this> */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(AttributeValue::class);
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->supplier_id === $user->getKey();
    }

    /** The chosen cover image first, then the rest in order — what the listing card shows. */
    public function primaryImage(): ?ProductMedia
    {
        $images = $this->media->where('type', ProductMedia::TYPE_IMAGE);

        return $images->firstWhere('is_cover', true) ?? $images->first();
    }
}
