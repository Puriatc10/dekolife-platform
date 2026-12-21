<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\AttributeValue;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductMedia;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Modules\Pricing\Application\PriceWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The product write path shared by the supplier panel, the admin panel and the CSV import
 * (REQ-CAT-005, پیوست ۷ بند ۴).
 *
 * This application service is the composition point between three modules: the Catalog record
 * itself, the per-level prices in Pricing (ADR-0011) and the initial balance in Inventory.
 * Everything happens in one transaction, so a product is never stored with prices but no stock,
 * or with an attribute from a category it no longer belongs to.
 *
 * Ownership is not decided here — the caller passes the supplier. The supplier controller
 * resolves the product *by owner* before calling `update()`, which is what makes another
 * supplier's product a 404 (REQ-STK-002 acceptance 2).
 */
final class ProductService
{
    public function __construct(
        private readonly PriceWriter $prices,
        private readonly StockService $stock,
        private readonly AuditLogger $audit,
        private readonly ProductImageService $images,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $supplier, array $data): Product
    {
        return $this->save(null, $supplier, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return $this->save($product, $product->supplier, $data);
    }

    /** Archived, not deleted: order lines from later phases must still resolve the product. */
    public function archive(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $product->forceFill(['status' => Product::STATUS_ARCHIVED])->save();

            $this->audit->log('catalog.product.archived', [], $product);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(?Product $product, User $supplier, array $data): Product
    {
        /** @var Category $category */
        $category = Category::query()->findOrFail((int) $data['category_id']);
        $brandId = $this->brandId($data['brand_id'] ?? null);

        return DB::transaction(function () use ($product, $supplier, $data, $category, $brandId): Product {
            $isNew = $product === null;
            $product ??= new Product(['supplier_id' => $supplier->getKey()]);

            $status = (string) ($data['status'] ?? $product->status ?? Product::STATUS_DRAFT);

            if (! in_array($status, Product::STATUSES, true)) {
                throw new DomainException('وضعیت محصول نامعتبر است.');
            }

            $product->fill([
                'category_id' => $category->getKey(),
                'brand_id' => $brandId,
                'sku' => trim((string) ($data['sku'] ?? $product->sku ?? '')),
                'slug' => $this->slug((string) ($data['slug'] ?? $data['name'] ?? $product->name ?? ''), $product),
                'name' => trim((string) ($data['name'] ?? $product->name ?? '')),
                'short_description' => $data['short_description'] ?? $product->short_description,
                'description' => $data['description'] ?? $product->description,
                'status' => $status,
                'published_at' => $status === Product::STATUS_PUBLISHED
                    ? ($product->published_at ?? now())
                    : $product->published_at,
            ]);

            if ($product->sku === '') {
                throw new DomainException('کد کالا (SKU) الزامی است.');
            }

            $product->save();

            $this->syncAttributes($product, $category, (array) ($data['attributes'] ?? []));

            // `media` is the internal/seeder URL path (demo images); the form sends `videos`
            // for links and `existing_images`/`cover_media_id` for uploaded image metadata.
            if (array_key_exists('media', $data)) {
                $this->syncMedia($product, (array) $data['media']);
            }

            if (array_key_exists('videos', $data)) {
                $this->syncVideos($product, array_values((array) $data['videos']));
            }

            if (array_key_exists('existing_images', $data) || array_key_exists('cover_media_id', $data)) {
                $this->images->syncMetadata(
                    $product,
                    (array) ($data['existing_images'] ?? []),
                    $data['cover_media_id'] ?? null,
                );
            }

            $this->syncSpecs($product, (array) ($data['specs'] ?? []));

            if (array_key_exists('prices', $data)) {
                $this->prices->sync($product, (array) $data['prices']);
            } elseif ($isNew) {
                throw new DomainException('قیمت محصول برای سطح پیش‌فرض لازم است.');
            }

            if (array_key_exists('stock', $data) && $data['stock'] !== null && $data['stock'] !== '') {
                $this->stock->setOnHand(
                    (int) $product->getKey(),
                    null,
                    (int) $data['stock'],
                    $isNew ? StockMovement::REASON_RESTOCK : StockMovement::REASON_CORRECTION,
                    $supplier,
                    note: $isNew ? 'موجودی اولیه' : 'ویرایش موجودی از فرم محصول',
                );
            }

            if (array_key_exists('variants', $data)) {
                $this->syncVariants($product, (array) $data['variants'], $supplier);
            }

            $this->audit->log(
                $isNew ? 'catalog.product.created' : 'catalog.product.updated',
                ['sku' => $product->sku, 'category' => $category->slug, 'status' => $status],
                $product,
            );

            return $product->refresh();
        });
    }

    private function brandId(int|string|null $brandId): ?int
    {
        if ($brandId === null || $brandId === '' || (int) $brandId === 0) {
            return null;
        }

        return Brand::query()->findOrFail((int) $brandId)->getKey();
    }

    /**
     * Write one typed value per attribute of the category, delete values for attributes the
     * category no longer defines, and refuse a save when a required attribute is empty
     * (REQ-CAT-005 acceptance 3).
     *
     * @param  array<string, mixed>  $values  keyed by attribute code
     */
    private function syncAttributes(Product $product, Category $category, array $values): void
    {
        $attributes = $category->attributes()->get();
        $errors = [];

        foreach ($attributes as $attribute) {
            $raw = $values[$attribute->code] ?? null;

            if ($raw === null || $raw === '') {
                if ($attribute->is_required) {
                    $errors['attributes.'.$attribute->code] = 'مقدار «'.$attribute->label_fa.'» الزامی است.';
                }

                AttributeValue::query()
                    ->where('product_id', $product->getKey())
                    ->where('attribute_id', $attribute->getKey())
                    ->delete();

                continue;
            }

            $typed = $this->typedValue($attribute, $raw, $errors);

            if ($typed === null) {
                continue;
            }

            AttributeValue::query()->updateOrCreate(
                ['product_id' => $product->getKey(), 'attribute_id' => $attribute->getKey()],
                $typed,
            );
        }

        // Values of attributes that belong to a previous category are dropped with the move.
        AttributeValue::query()
            ->where('product_id', $product->getKey())
            ->whereNotIn('attribute_id', $attributes->pluck('id')->all())
            ->delete();

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, string>  $errors
     * @return array{value_text: string|null, value_num: string|null, value_bool: bool|null}|null
     */
    private function typedValue(Attribute $attribute, mixed $raw, array &$errors): ?array
    {
        $empty = ['value_text' => null, 'value_num' => null, 'value_bool' => null];

        return match ($attribute->type) {
            Attribute::TYPE_NUMBER => is_numeric($raw)
                ? ['value_num' => (string) $raw] + $empty
                : $this->attributeError($errors, $attribute, 'باید عدد باشد.'),
            Attribute::TYPE_BOOLEAN => ['value_bool' => (bool) filter_var($raw, FILTER_VALIDATE_BOOLEAN)] + $empty,
            Attribute::TYPE_SELECT => in_array((string) $raw, (array) $attribute->options, true)
                ? ['value_text' => (string) $raw] + $empty
                : $this->attributeError($errors, $attribute, 'مقدار انتخابی مجاز نیست.'),
            default => ['value_text' => Str::limit((string) $raw, 191, '')] + $empty,
        };
    }

    /** @param  array<string, string>  $errors */
    private function attributeError(array &$errors, Attribute $attribute, string $message): null
    {
        $errors['attributes.'.$attribute->code] = '«'.$attribute->label_fa.'» '.$message;

        return null;
    }

    /**
     * Internal URL-media path (DemoSeeder): URL-pointing rows only. Uploaded images carry a
     * storage `path` and are owned by ProductImageService, so they are deliberately left
     * untouched here.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncMedia(Product $product, array $items): void
    {
        $rows = [];

        foreach ($items as $index => $item) {
            $url = trim((string) ($item['url'] ?? ''));

            if ($url === '') {
                continue;
            }

            $type = ($item['type'] ?? ProductMedia::TYPE_IMAGE) === ProductMedia::TYPE_VIDEO
                ? ProductMedia::TYPE_VIDEO
                : ProductMedia::TYPE_IMAGE;

            $poster = trim((string) ($item['poster_url'] ?? '')) ?: null;

            if ($type === ProductMedia::TYPE_VIDEO && $poster === null) {
                throw ValidationException::withMessages([
                    'media' => 'برای ویدئو، تصویر پوستر الزامی است.',
                ]);
            }

            $rows[] = [
                'type' => $type,
                'url' => $url,
                'poster_url' => $type === ProductMedia::TYPE_VIDEO ? $poster : null,
                'alt' => Str::limit(trim((string) ($item['alt'] ?? '')), 200, '') ?: null,
                'sort_order' => $index,
            ];
        }

        $product->media()->whereNull('path')->delete();
        $product->media()->createMany($rows);
    }

    /**
     * Video links (Aparat/YouTube, validated as https in the request). The form owns the
     * whole video list: rows not submitted are removed.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncVideos(Product $product, array $items): void
    {
        $rows = [];
        $order = 100;

        foreach ($items as $item) {
            $url = trim((string) ($item['url'] ?? ''));

            if ($url === '') {
                continue;
            }

            $rows[] = [
                'type' => ProductMedia::TYPE_VIDEO,
                'url' => $url,
                'poster_url' => trim((string) ($item['poster_url'] ?? '')) ?: null,
                'alt' => Str::limit(trim((string) ($item['alt'] ?? '')), 200, '') ?: null,
                'sort_order' => $order++,
            ];
        }

        $product->media()->where('type', ProductMedia::TYPE_VIDEO)->delete();
        $product->media()->createMany($rows);
    }

    /** @param  array<int, array<string, mixed>>  $items */
    private function syncSpecs(Product $product, array $items): void
    {
        $rows = [];

        foreach ($items as $index => $item) {
            $label = trim((string) ($item['label'] ?? ''));
            $value = trim((string) ($item['value'] ?? ''));

            if ($label === '' || $value === '') {
                continue;
            }

            $rows[] = ['label' => $label, 'value' => $value, 'sort_order' => $index];
        }

        $product->specs()->delete();
        $product->specs()->createMany($rows);
    }

    /**
     * Variants are upserted by SKU so their stock rows survive an edit; a variant removed from
     * the form is deleted, and its stock rows cascade.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncVariants(Product $product, array $items, User $actor): void
    {
        $keep = [];

        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));

            if ($sku === '' || $title === '') {
                continue;
            }

            $existing = ProductVariant::query()->where('sku', $sku)->first();

            if ($existing !== null && $existing->product_id !== $product->getKey()) {
                throw new DomainException('کد تنوع (SKU) به محصول دیگری تعلق دارد.');
            }

            $variant = ProductVariant::query()->updateOrCreate(
                ['sku' => $sku],
                ['product_id' => $product->getKey(), 'title' => $title, 'is_active' => true],
            );

            $keep[] = $variant->getKey();

            if (array_key_exists('on_hand', $item) && $item['on_hand'] !== null && $item['on_hand'] !== '') {
                $this->stock->setOnHand(
                    (int) $product->getKey(),
                    (int) $variant->getKey(),
                    (int) $item['on_hand'],
                    StockMovement::REASON_CORRECTION,
                    $actor,
                    note: 'موجودی تنوع از فرم محصول',
                );
            }
        }

        ProductVariant::query()
            ->where('product_id', $product->getKey())
            ->whereNotIn('id', $keep)
            ->delete();
    }

    private function slug(string $value, Product $product): string
    {
        $base = Str::slug(trim($value));

        if ($base === '') {
            $base = 'product-'.Str::lower(Str::random(6));
        }

        $slug = $base;
        $suffix = 1;

        while (Product::query()->where('slug', $slug)
            ->when($product->exists, fn ($q) => $q->whereKeyNot($product->getKey()))
            ->exists()) {
            $slug = $base.'-'.(++$suffix);
        }

        return $slug;
    }
}
