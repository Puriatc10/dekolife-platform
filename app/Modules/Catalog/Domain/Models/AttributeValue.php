<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product's value for one attribute (ADR-0010). Exactly one of the three typed columns is
 * written; the unique index on (product_id, attribute_id) means a filter can only ever match a
 * product once.
 *
 * @property int $id
 * @property int $product_id
 * @property int $attribute_id
 * @property string|null $value_text
 * @property string|null $value_num
 * @property bool|null $value_bool
 * @property-read Attribute $attribute
 */
final class AttributeValue extends Model
{
    protected $table = 'cat_product_attribute_values';

    protected $fillable = ['product_id', 'attribute_id', 'value_text', 'value_num', 'value_bool'];

    protected function casts(): array
    {
        return ['value_bool' => 'boolean'];
    }

    /** @return BelongsTo<Attribute, $this> */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** The value as the product page prints it, with the unit when the definition has one. */
    public function display(): string
    {
        $attribute = $this->attribute;

        $value = match ($attribute?->type) {
            Attribute::TYPE_NUMBER => rtrim(rtrim((string) $this->value_num, '0'), '.'),
            Attribute::TYPE_BOOLEAN => $this->value_bool ? 'دارد' : 'ندارد',
            default => (string) $this->value_text,
        };

        $unit = $attribute->unit;

        return $unit === null || $unit === '' || $value === '' ? $value : $value.' '.$unit;
    }

    /** The stored value without decoration — what the edit form repopulates. */
    public function rawValue(): string
    {
        return match ($this->attribute?->type) {
            Attribute::TYPE_NUMBER => rtrim(rtrim((string) $this->value_num, '0'), '.'),
            Attribute::TYPE_BOOLEAN => $this->value_bool ? '1' : '0',
            default => (string) $this->value_text,
        };
    }
}
