<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Rules;

use App\Modules\Catalog\Application\ProductImageService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Server-side image inspection for the product gallery form: the same checks the upload
 * service enforces, surfaced as a form validation error before anything is written.
 */
final class SecureImage implements ValidationRule
{
    public function __construct(private readonly ?ProductImageService $images = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('فایل تصویر ارسال نشده است.');

            return;
        }

        $error = ($this->images ?? app(ProductImageService::class))->validationError($value);

        if ($error !== null) {
            $fail($error);
        }
    }
}
