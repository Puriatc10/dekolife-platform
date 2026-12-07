<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Category;
use DomainException;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Attribute definitions per category (REQ-CAT-006, ADR-0010).
 *
 * A type change is refused while any product has a value: the value lives in a typed column,
 * so turning `thickness` from number into text would either lose data or leave the number
 * column indexing rows the definition no longer describes.
 */
final class AttributeService
{
    /**
     * @param  array{code?: string, label_fa: string, type: string, unit?: string|null, is_filterable?: bool|int|string, is_required?: bool|int|string, options?: array<int, string>|string|null, sort_order?: int|string}  $data
     */
    public function create(Category $category, array $data): Attribute
    {
        $type = (string) $data['type'];

        if (! in_array($type, Attribute::TYPES, true)) {
            throw new InvalidArgumentException('نوع ویژگی نامعتبر است.');
        }

        return Attribute::query()->create([
            'category_id' => $category->getKey(),
            'code' => $this->code($data['code'] ?? $data['label_fa'], (int) $category->getKey(), null),
            'label_fa' => trim((string) $data['label_fa']),
            'type' => $type,
            'unit' => $data['unit'] ?? null,
            'is_filterable' => (bool) ($data['is_filterable'] ?? false),
            'is_required' => (bool) ($data['is_required'] ?? false),
            'options' => $this->options($type, $data['options'] ?? null),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
    }

    /**
     * @param  array{code?: string, label_fa?: string, type?: string, unit?: string|null, is_filterable?: bool|int|string, is_required?: bool|int|string, options?: array<int, string>|string|null, sort_order?: int|string}  $data
     */
    public function update(Attribute $attribute, array $data): Attribute
    {
        if (array_key_exists('type', $data) && $data['type'] !== $attribute->type) {
            if ($attribute->values()->exists()) {
                throw new DomainException('نوع ویژگی‌ای که مقدار دارد قابل تغییر نیست.');
            }

            if (! in_array($data['type'], Attribute::TYPES, true)) {
                throw new InvalidArgumentException('نوع ویژگی نامعتبر است.');
            }

            $attribute->type = (string) $data['type'];
        }

        if (array_key_exists('code', $data)) {
            $attribute->code = $this->code((string) $data['code'], (int) $attribute->category_id, $attribute);
        }

        foreach (['label_fa', 'unit', 'sort_order'] as $field) {
            if (array_key_exists($field, $data)) {
                $attribute->{$field} = $field === 'sort_order' ? (int) $data[$field] : $data[$field];
            }
        }

        foreach (['is_filterable', 'is_required'] as $field) {
            if (array_key_exists($field, $data)) {
                $attribute->{$field} = (bool) $data[$field];
            }
        }

        if (array_key_exists('options', $data) || $attribute->type === Attribute::TYPE_SELECT) {
            $attribute->options = $this->options($attribute->type, $data['options'] ?? $attribute->options);
        }

        $attribute->save();

        return $attribute->refresh();
    }

    public function delete(Attribute $attribute): void
    {
        $attribute->delete();
    }

    private function code(string $value, int $categoryId, ?Attribute $attribute): string
    {
        $code = Str::slug(trim($value), '_');

        if ($code === '') {
            throw new InvalidArgumentException('کد ویژگی نامعتبر است.');
        }

        $exists = Attribute::query()
            ->where('category_id', $categoryId)
            ->where('code', $code)
            ->when($attribute !== null, fn ($q) => $q->whereKeyNot($attribute->getKey()))
            ->exists();

        if ($exists) {
            throw new DomainException('این کد ویژگی در این دسته‌بندی وجود دارد.');
        }

        return $code;
    }

    /**
     * @param  array<int, string>|string|null  $options
     * @return array<int, string>|null
     */
    private function options(string $type, string|array|null $options): ?array
    {
        if ($type !== Attribute::TYPE_SELECT) {
            return null;
        }

        if (is_string($options)) {
            $options = array_map('trim', explode(',', $options));
        }

        $options = array_values(array_filter((array) $options, static fn ($option): bool => $option !== ''));

        if ($options === []) {
            throw new InvalidArgumentException('ویژگی انتخابی حداقل یک گزینه لازم دارد.');
        }

        return $options;
    }
}
