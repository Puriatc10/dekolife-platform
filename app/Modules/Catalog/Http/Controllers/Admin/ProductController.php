<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Admin;

use App\Models\User;
use App\Modules\Catalog\Application\ProductImageService;
use App\Modules\Catalog\Application\ProductService;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Http\Requests\AdminProductRequest;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Pricing\Application\PriceResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Full catalog management (REQ-CAT-003/005, پیوست ۷ بند ۴): the admin sees every product, may
 * create one for any supplier, and edits prices, attributes, media and stock through the same
 * form the supplier uses.
 */
final class ProductController
{
    public function __construct(
        private readonly ProductService $products,
        private readonly PriceResolver $prices,
        private readonly StockService $stock,
        private readonly ProductImageService $images,
    ) {}

    public function index(Request $request): View
    {
        $list = Product::query()
            ->with(['category', 'brand', 'supplier', 'media'])
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->orderByDesc('id')
            ->paginate(20);

        return view('catalog::panel.products', [
            'title' => 'همهٔ محصولات',
            'panel' => 'admin',
            'products' => $list,
            'priceRows' => $this->prices->allForMany($list->items()),
            'stock' => $this->stock->availableByProduct(array_map(
                static fn (Product $product): int => (int) $product->getKey(),
                $list->items(),
            )),
        ]);
    }

    public function create(Request $request): View
    {
        $category = $request->filled('category')
            ? Category::query()->find((int) $request->query('category'))
            : null;

        return view('catalog::products.form', [
            'product' => null,
            'categories' => Category::selectOptions(),
            'brands' => Brand::query()->orderBy('name_fa')->get(),
            'category' => $category,
            'attributes' => $category === null ? collect() : $category->attributes,
            'attributeValues' => collect(),
            'priceRows' => [],
            'stock' => 0,
            'suppliers' => $this->suppliers(),
            'action' => route('admin.catalog.products.store'),
            'panel' => 'admin',
            'title' => 'محصول جدید (ادمین)',
        ]);
    }

    public function store(AdminProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $supplier = User::query()->findOrFail((int) $data['supplier_id']);

        $files = array_values((array) $request->file('images', []));

        foreach ($files as $index => $file) {
            $error = $this->images->validationError($file);

            if ($error !== null) {
                throw ValidationException::withMessages(['images.'.$index => $error]);
            }
        }

        $product = $this->products->create($supplier, $data);

        if ($files !== []) {
            $this->images->storeMany($product, $files);
        }

        return redirect()
            ->route('admin.catalog.products.edit', $product)
            ->with('status', 'محصول ثبت شد.');
    }

    public function edit(Product $product): View
    {
        $product->load(['media', 'specs', 'variants', 'category']);
        $category = $product->category;

        return view('catalog::products.form', [
            'product' => $product,
            'categories' => Category::selectOptions(),
            'brands' => Brand::query()->orderBy('name_fa')->get(),
            'category' => $category,
            'attributes' => $category->attributes()->get(),
            'attributeValues' => $product->attributeValues()->with('attribute')->get()
                ->mapWithKeys(static fn ($value): array => [$value->attribute->code => $value]),
            'priceRows' => $this->prices->allForMany([$product])[(int) $product->getKey()] ?? [],
            'stock' => $this->stock->availableFor((int) $product->getKey()),
            'suppliers' => $this->suppliers(),
            'action' => route('admin.catalog.products.update', $product),
            'panel' => 'admin',
            'title' => 'ویرایش محصول',
        ]);
    }

    public function update(AdminProductRequest $request, Product $product): RedirectResponse
    {
        $this->products->update($product, $request->validated());

        return redirect()
            ->route('admin.catalog.products.edit', $product)
            ->with('status', 'محصول به‌روزرسانی شد.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->products->archive($product);

        return redirect()
            ->route('admin.catalog.products.index')
            ->with('status', 'محصول بایگانی شد.');
    }

    /** @return Collection<int, User> */
    private function suppliers()
    {
        return User::query()
            ->whereHas('roles', fn ($query) => $query->where('code', RoleCode::Supplier->value))
            ->orderBy('name')
            ->get();
    }
}
