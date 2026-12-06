<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A node of the admin-managed category tree (REQ-CAT-003).
 *
 * `path` is the materialised chain of ids ("/3/7/12/") and `depth` its length minus one; the
 * listing uses `path LIKE '/3/7/%'` to include a subtree without a recursive query, and the
 * service refuses a fourth level. `parent_id` is kept as well, because the admin screen edits
 * the adjacency and the path is derived, never typed.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $slug
 * @property string $name_fa
 * @property string|null $description
 * @property int $depth
 * @property string $path
 * @property int $sort_order
 * @property bool $is_active
 * @property-read Category|null $parent
 * @property-read Collection<int, Category> $children
 */
final class Category extends Model
{
    /** Deepest allowed node: the contract's tree is a navigation aid, not an ontology. */
    public const MAX_DEPTH = 2;   // 0-based: root → child → grandchild

    protected $table = 'cat_categories';

    protected $fillable = [
        'parent_id', 'slug', 'name_fa', 'description', 'depth', 'path', 'sort_order', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'depth' => 'integer'];
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return HasMany<Attribute, $this> */
    public function attributes(): HasMany
    {
        return $this->hasMany(Attribute::class)->orderBy('sort_order');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * Flat [id => indented label] list for a parent picker, ordered by the tree so a child
     * always follows its parent.
     *
     * @return array<int, string>
     */
    public static function selectOptions(): array
    {
        $byParent = self::query()
            ->orderBy('sort_order')
            ->orderBy('name_fa')
            ->get()
            ->groupBy(static fn (self $category): int => (int) ($category->parent_id ?? 0));

        $options = [];

        $walk = function (int $parentKey, int $depth) use (&$walk, &$options, $byParent): void {
            foreach ($byParent->get($parentKey, collect()) as $category) {
                $options[(int) $category->getKey()] = str_repeat('— ', $depth).$category->name_fa;
                $walk((int) $category->getKey(), $depth + 1);
            }
        };

        $walk(0, 0);

        return $options;
    }
}
