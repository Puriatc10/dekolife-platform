<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A category-scoped attribute definition (REQ-CAT-006, ADR-0010).
 *
 * `type` decides which value column is written (`value_text`, `value_num`, `value_bool`);
 * `is_filterable` is what puts the attribute in the category sidebar, and `is_required` is what
 * blocks a product save when the value is missing (REQ-CAT-005 acceptance 3).
 *
 * @property int $id
 * @property int $category_id
 * @property string $code
 * @property string $label_fa
 * @property string $type
 * @property string|null $unit
 * @property bool $is_filterable
 * @property bool $is_required
 * @property array<int, string>|null $options
 * @property int $sort_order
 */
final class Attribute extends Model
{
    public const TYPE_TEXT = 'text';

    public const TYPE_NUMBER = 'number';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_SELECT = 'select';

    /** @var array<int, string> */
    public const TYPES = [self::TYPE_TEXT, self::TYPE_NUMBER, self::TYPE_BOOLEAN, self::TYPE_SELECT];

    protected $table = 'cat_attributes';

    protected $fillable = [
        'category_id', 'code', 'label_fa', 'type', 'unit',
        'is_filterable', 'is_required', 'options', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_filterable' => 'boolean',
            'is_required' => 'boolean',
            'options' => 'array',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<AttributeValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class);
    }

    public function isNumeric(): bool
    {
        return $this->type === self::TYPE_NUMBER;
    }
}
