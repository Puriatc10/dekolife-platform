<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Admin;

use App\Modules\Catalog\Application\AttributeService;
use App\Modules\Catalog\Application\CategoryService;
use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Category;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Category tree and its attribute definitions, from the admin panel (REQ-CAT-003, REQ-CAT-006).
 *
 * The controller validates shape; CategoryService owns the invariants (depth, subtree paths,
 * deletion guard). Domain refusals are turned into field errors rather than 500s so the admin
 * sees «این دسته‌بندی محصول دارد» next to the form.
 */
final class CategoryController
{
    public function __construct(
        private readonly CategoryService $categories,
        private readonly AttributeService $attributes,
    ) {}

    public function index(): View
    {
        return view('catalog::admin.categories.index', [
            'categories' => Category::query()
                ->with(['attributes', 'parent'])
                ->withCount('products')
                ->orderBy('path')
                ->get(),
            'options' => Category::selectOptions(),
        ]);
    }

    public function edit(Category $category): View
    {
        return view('catalog::admin.categories.edit', [
            'category' => $category,
            'categories' => Category::selectOptions(),
            'attributes' => $category->attributes()->get(),
            'types' => Attribute::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateCategory($request);

        try {
            $this->categories->create($data);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['name_fa' => $e->getMessage()]);
        }

        return back()->with('status', 'دسته‌بندی ایجاد شد.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validateCategory($request);

        try {
            $this->categories->update($category, $data);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['name_fa' => $e->getMessage()]);
        }

        return back()->with('status', 'دسته‌بندی به‌روزرسانی شد.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        try {
            $this->categories->delete($category);
        } catch (DomainException $e) {
            return back()->withErrors(['category' => $e->getMessage()]);
        }

        return back()->with('status', 'دسته‌بندی حذف شد.');
    }

    public function storeAttribute(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validateAttribute($request);

        try {
            $this->attributes->create($category, $data);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['attribute' => $e->getMessage()]);
        }

        return back()->with('status', 'ویژگی افزوده شد.');
    }

    public function updateAttribute(Request $request, Category $category, Attribute $attribute): RedirectResponse
    {
        abort_unless($attribute->category_id === $category->getKey(), 404);

        $data = $this->validateAttribute($request);

        try {
            $this->attributes->update($attribute, $data);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['attribute' => $e->getMessage()]);
        }

        return back()->with('status', 'ویژگی به‌روزرسانی شد.');
    }

    public function destroyAttribute(Category $category, Attribute $attribute): RedirectResponse
    {
        abort_unless($attribute->category_id === $category->getKey(), 404);

        $this->attributes->delete($attribute);

        return back()->with('status', 'ویژگی حذف شد.');
    }

    /** @return array<string, mixed> */
    private function validateCategory(Request $request): array
    {
        return $request->validate([
            'name_fa' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', Rule::exists('cat_categories', 'id')],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validateAttribute(Request $request): array
    {
        return $request->validate([
            'label_fa' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:64'],
            'type' => ['required', Rule::in(Attribute::TYPES)],
            'unit' => ['nullable', 'string', 'max:24'],
            'is_filterable' => ['nullable', 'boolean'],
            'is_required' => ['nullable', 'boolean'],
            'options' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
    }
}
