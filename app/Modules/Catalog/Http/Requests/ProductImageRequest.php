<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Application\ProductImageService;
use App\Modules\Catalog\Http\Rules\SecureImage;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The gallery upload endpoint (supplier and admin). Multiple images per request; each is
 * inspected server-side before anything is stored.
 */
final class ProductImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:'.ProductImageService::MAX_PER_PRODUCT],
            'images.*' => ['bail', 'file', 'max:5120', new SecureImage],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'images.required' => 'حداقل یک تصویر انتخاب کنید.',
            'images.array' => 'فایل‌های تصویر نامعتبر است.',
            'images.max' => 'حداکثر '.ProductImageService::MAX_PER_PRODUCT.' تصویر برای هر محصول مجاز است.',
            'images.*.uploaded' => 'بارگذاری تصویر ناموفق بود؛ حجم هر تصویر حداکثر ۵ مگابایت است.',
            'images.*.file' => 'فایل تصویر نامعتبر است.',
            'images.*.max' => 'حجم هر تصویر حداکثر ۵ مگابایت است.',
        ];
    }
}
