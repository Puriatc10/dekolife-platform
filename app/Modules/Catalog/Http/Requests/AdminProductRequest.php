<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Admin's version of the product form: the same fields plus the supplier the product belongs
 * to (پیوست ۷ بند ۴: the admin form creates products on behalf of a supplier).
 */
final class AdminProductRequest extends ProductRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'supplier_id' => ['required', 'integer', Rule::exists('users', 'id')],
        ]);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return parent::messages() + [
            'supplier_id.required' => 'تأمین‌کنندهٔ محصول را انتخاب کنید.',
        ];
    }
}
