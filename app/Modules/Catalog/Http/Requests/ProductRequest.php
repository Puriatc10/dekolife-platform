<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Http\Rules\SecureImage;
use App\Modules\Catalog\Http\Rules\VideoUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The product form, as submitted by a supplier (پیوست ۷ بند ۴).
 *
 * Images are uploaded files (`images[]`, jpeg/png/webp only — validated server-side by
 * SecureImage and re-encoded by ProductImageService); videos are https links on Aparat or
 * YouTube (`videos[n][url]`). Existing image rows are edited by id under `existing_images`.
 *
 * Shape of the payload (all rows are repeatable and skipped when empty by ProductService):
 *
 *   images[]                        file upload (create form; edit uploads through the media endpoint)
 *   videos[n][id|url|poster_url|alt]
 *   existing_images[id][alt|sort_order] + cover_media_id
 *   prices[role_code][amount|discount_percent]
 *   specs[n][label|value]
 *   attributes[attribute_code] = value
 *   stock = integer            (product-level on-hand)
 *   variants[n][sku|title|on_hand]
 *
 * Authorization lives on the route (`active-role:supplier`); ownership is checked against the
 * resolved product before this request's rules ever see it.
 */
class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'category_id' => ['required', 'integer', Rule::exists('cat_categories', 'id')],
            'brand_id' => ['nullable', 'integer', Rule::exists('cat_brands', 'id')],
            'sku' => [
                'required', 'string', 'max:64',
                Rule::unique('cat_products', 'sku')->ignore($product?->getKey()),
            ],
            'slug' => ['nullable', 'string', 'max:160'],
            'name' => ['required', 'string', 'max:200'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['required', Rule::in(Product::STATUSES)],

            'prices' => ['required', 'array'],
            'prices.consumer.amount' => ['required', 'integer', 'min:0'],
            'prices.*.amount' => ['nullable', 'integer', 'min:0'],
            'prices.*.discount_percent' => ['nullable', 'integer', 'between:0,90'],

            'images' => ['array', 'max:10'],
            'images.*' => ['bail', 'file', 'max:5120', new SecureImage],

            'videos' => ['array', 'max:10'],
            'videos.*.id' => ['nullable', 'integer'],
            'videos.*.url' => ['nullable', 'string', 'max:500', new VideoUrl],
            'videos.*.poster_url' => ['nullable', 'string', 'max:500', 'url:https'],
            'videos.*.alt' => ['nullable', 'string', 'max:200'],

            'existing_images' => ['array', 'max:10'],
            'existing_images.*.alt' => ['nullable', 'string', 'max:200'],
            'existing_images.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'cover_media_id' => ['nullable', 'integer', 'min:1'],

            'specs' => ['array', 'max:30'],
            'specs.*.label' => ['nullable', 'string', 'max:120'],
            'specs.*.value' => ['nullable', 'string', 'max:500'],

            'attributes' => ['array'],

            'stock' => ['nullable', 'integer', 'min:0'],

            'variants' => ['array', 'max:20'],
            'variants.*.sku' => ['nullable', 'string', 'max:64', 'distinct'],
            'variants.*.title' => ['nullable', 'string', 'max:160'],
            'variants.*.on_hand' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'prices.consumer.amount.required' => 'قیمت سطح مصرف‌کننده (پیش‌فرض) الزامی است.',
            'prices.consumer.amount.integer' => 'مبلغ قیمت باید عدد صحیح نامنفی باشد.',
            'prices.consumer.amount.min' => 'مبلغ قیمت نمی‌تواند منفی باشد.',
            'prices.required' => 'قیمت سطح پیش‌فرض الزامی است.',
            'prices.*.amount.integer' => 'مبلغ قیمت باید عدد صحیح نامنفی باشد.',
            'prices.*.amount.min' => 'مبلغ قیمت نمی‌تواند منفی باشد.',
            'prices.*.discount_percent.integer' => 'درصد تخفیف باید عدد صحیح بین ۰ و ۹۰ باشد.',
            'prices.*.discount_percent.between' => 'درصد تخفیف باید بین ۰ و ۹۰ باشد.',
            'stock.integer' => 'موجودی انبار باید عدد صحیح نامنفی باشد.',
            'stock.min' => 'موجودی انبار نمی‌تواند منفی شود.',
            'variants.*.on_hand.integer' => 'موجودی تنوع باید عدد صحیح نامنفی باشد.',
            'variants.*.on_hand.min' => 'موجودی تنوع نمی‌تواند منفی شود.',
            'sku.unique' => 'این کد کالا قبلاً ثبت شده است.',
            'category_id.required' => 'دسته‌بندی محصول را انتخاب کنید.',
            'images.max' => 'حداکثر ۱۰ تصویر برای هر محصول مجاز است.',
            'images.*.uploaded' => 'بارگذاری تصویر ناموفق بود؛ حجم هر تصویر حداکثر ۵ مگابایت است.',
            'images.*.file' => 'فایل تصویر نامعتبر است.',
            'images.*.max' => 'حجم هر تصویر حداکثر ۵ مگابایت است.',
            'videos.max' => 'حداکثر ۱۰ ویدئو برای هر محصول مجاز است.',
            'videos.*.poster_url.url' => 'نشانی پوستر ویدئو باید یک آدرس https معتبر باشد.',
            'cover_media_id.integer' => 'تصویر کاور انتخاب‌شده نامعتبر است.',
        ];
    }
}
