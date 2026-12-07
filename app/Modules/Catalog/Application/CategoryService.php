<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The category tree's only writer (REQ-CAT-003).
 *
 * Invariants: depth ≤ Category::MAX_DEPTH, `path` always `/ancestor/…/self/`, and a node with
 * children or products cannot be deleted. A move rewrites the path of the whole subtree, which
 * is why the path is stored: the listing then filters with one prefix match instead of a
 * recursive query.
 */
final class CategoryService
{
    /**
     * @param  array{parent_id?: int|string|null, slug?: string, name_fa: string, description?: string|null, sort_order?: int|string, is_active?: bool|int|string}  $data
     */
    public function create(array $data): Category
    {
        return DB::transaction(function () use ($data): Category {
            $parent = $this->parentFrom($data['parent_id'] ?? null);

            $category = Category::query()->create([
                'parent_id' => $parent?->getKey(),
                'slug' => $this->slug($data['slug'] ?? $data['name_fa'], null),
                'name_fa' => trim((string) $data['name_fa']),
                'description' => $data['description'] ?? null,
                'depth' => $parent === null ? 0 : $parent->depth + 1,
                'path' => '/',
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->assertDepth($category);
            $this->writePath($category, $parent);

            return $category->refresh();
        });
    }

    /**
     * @param  array{parent_id?: int|string|null, slug?: string, name_fa?: string, description?: string|null, sort_order?: int|string, is_active?: bool|int|string}  $data
     */
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            $oldPath = $category->path;
            $oldSlug = $category->slug;

            if (array_key_exists('parent_id', $data)) {
                $parent = $this->parentFrom($data['parent_id']);

                if ($parent !== null && ($parent->getKey() === $category->getKey() || str_starts_with($parent->path, $oldPath))) {
                    throw new DomainException('دسته‌بندی نمی‌تواند زیرمجموعهٔ خودش قرار بگیرد.');
                }

                $category->parent_id = $parent?->getKey();
                $category->depth = $parent === null ? 0 : $parent->depth + 1;
            } else {
                $parent = $category->parent;
            }

            if (array_key_exists('slug', $data) && trim((string) $data['slug']) !== '') {
                $category->slug = $this->slug((string) $data['slug'], $category);
            }

            if (array_key_exists('name_fa', $data)) {
                $category->name_fa = trim((string) $data['name_fa']);
            }

            if (array_key_exists('description', $data)) {
                $category->description = $data['description'];
            }

            if (array_key_exists('sort_order', $data)) {
                $category->sort_order = (int) $data['sort_order'];
            }

            if (array_key_exists('is_active', $data)) {
                $category->is_active = (bool) $data['is_active'];
            }

            $this->assertDepth($category);
            $category->save();

            $this->writePath($category, $parent);
            $this->rewriteSubtree($category, $oldPath);
            $this->rememberSlug($category, $oldSlug);

            return $category->refresh();
        });
    }

    /** Deletion is refused while anything still points at the node (REQ-CAT-003 acceptance 2). */
    public function delete(Category $category): void
    {
        if ($category->children()->exists()) {
            throw new DomainException('این دسته‌بندی زیرمجموعه دارد و حذف نمی‌شود.');
        }

        if (Product::query()->where('category_id', $category->getKey())->exists()) {
            throw new DomainException('این دسته‌بندی محصول دارد و حذف نمی‌شود.');
        }

        DB::transaction(static fn () => $category->delete());
    }

    private function parentFrom(int|string|null $parentId): ?Category
    {
        if ($parentId === null || $parentId === '' || (int) $parentId === 0) {
            return null;
        }

        return Category::query()->findOrFail((int) $parentId);
    }

    private function assertDepth(Category $category): void
    {
        if ($category->depth > Category::MAX_DEPTH) {
            throw new DomainException('عمق دسته‌بندی حداکثر سه سطح است.');
        }
    }

    private function writePath(Category $category, ?Category $parent): void
    {
        $prefix = $parent === null ? '/' : $parent->path;

        $category->path = $prefix.$category->getKey().'/';
        $category->saveQuietly();
    }

    /** After a move, every descendant's stored path must follow the new prefix. */
    private function rewriteSubtree(Category $category, string $oldPath): void
    {
        if ($oldPath === $category->path) {
            return;
        }

        $descendants = Category::query()->where('path', 'like', $oldPath.'%')->whereKeyNot($category->getKey())->get();

        foreach ($descendants as $descendant) {
            $descendant->path = $category->path.substr($descendant->path, strlen($oldPath));
            $descendant->depth = substr_count(rtrim($descendant->path, '/'), '/');
            $descendant->saveQuietly();
        }
    }

    private function rememberSlug(Category $category, string $oldSlug): void
    {
        if ($oldSlug === $category->slug) {
            return;
        }

        DB::table('cat_category_slug_history')->insertOrIgnore([
            'category_id' => $category->getKey(),
            'slug' => $oldSlug,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function slug(string $value, ?Category $category): string
    {
        $slug = Str::slug(trim($value));

        if ($slug === '') {
            throw new InvalidArgumentException('نشانی دسته‌بندی نامعتبر است.');
        }

        $exists = Category::query()->where('slug', $slug)
            ->when($category !== null, fn ($q) => $q->whereKeyNot($category->getKey()))
            ->exists();

        if ($exists) {
            throw new DomainException('این نشانی (slug) قبلاً استفاده شده است.');
        }

        return $slug;
    }
}
