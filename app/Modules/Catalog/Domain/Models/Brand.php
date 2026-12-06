<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A brand filter value (پیوست ۲ بند ۳). Global, not per supplier: «کناف» must be one filter
 * option regardless of who sells the product.
 *
 * @property int $id
 * @property string $slug
 * @property string $name_fa
 * @property string|null $name_en
 * @property bool $is_active
 */
final class Brand extends Model
{
    protected $table = 'cat_brands';

    protected $fillable = ['slug', 'name_fa', 'name_en', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
