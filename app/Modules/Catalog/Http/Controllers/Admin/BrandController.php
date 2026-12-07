<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Admin;

use App\Modules\Catalog\Domain\Models\Brand;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Brand CRUD (پیوست ۲ بند ۳'s brand filter, پیوست ۷ بند ۴'s product form).
 *
 * A brand used by products is never deleted — the filter value would disappear from historical
 * products. Deactivate it instead; the controller refuses the delete and says so.
 */
final class BrandController
{
    public function index(): View
    {
        return view('catalog::admin.brands.index', [
            'brands' => Brand::query()->withCount('products')->orderBy('name_fa')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name_fa' => ['required', 'string', 'max:160'],
            'name_en' => ['nullable', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:120'],
        ]);

        Brand::query()->create([
            'slug' => $this->slug($data['slug'] ?? $data['name_fa']),
            'name_fa' => trim($data['name_fa']),
            'name_en' => $data['name_en'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('status', 'برند ایجاد شد.');
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $data = $request->validate([
            'name_fa' => ['required', 'string', 'max:160'],
            'name_en' => ['nullable', 'string', 'max:160'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $brand->fill($data + ['is_active' => $request->boolean('is_active')])->save();

        return back()->with('status', 'برند به‌روزرسانی شد.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        if ($brand->products()->exists()) {
            return back()->withErrors(['brand' => 'این برند محصول دارد؛ به‌جای حذف آن را غیرفعال کنید.']);
        }

        $brand->delete();

        return back()->with('status', 'برند حذف شد.');
    }

    private function slug(string $value): string
    {
        $base = Str::slug(trim($value)) ?: 'brand';
        $slug = $base;
        $suffix = 1;

        while (Brand::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$suffix);
        }

        return $slug;
    }
}
