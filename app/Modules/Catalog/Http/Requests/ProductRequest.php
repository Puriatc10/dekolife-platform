<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The product form, as submitted by a supplier (پیوست ۷ بند ۴).
 *
 * Shape of the payload (all rows are repeatable and skipped when empty by ProductService):
 *
 *   prices[role_code][amount|discount_percent]
 *   media[n][type|url|poster_url|alt]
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

            'media' => ['array', 'max:12'],
            'media.*.type' => ['nullable', Rule::in(['image', 'video'])],
            'media.*.url' => ['nullable', 'string', 'max:500'],
            'media.*.poster_url' => ['nullable', 'string', 'max:500'],
            'media.*.alt' => ['nullable', 'string', 'max:200'],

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
            'media.max' => 'حداکثر ۱۲ فایل رسانه مجاز است.',
        ];
    }
}
