<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Supplier;

use App\Modules\Catalog\Application\ProductImageService;
use App\Modules\Catalog\Application\ProductService;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Http\Requests\ProductRequest;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Pricing\Application\PriceResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * The supplier's own products (پیوست ۱۱ بند ۱: «پنل مستقل هر تولیدکننده ... مدیریت موجودی،
 * قیمت‌گذاری»).
 *
 * Every lookup is scoped by `supplier_id` before the model is returned, so another supplier's
 * product id answers 404 — not 403, which would confirm that the id exists (REQ-STK-002
 * acceptance 2).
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
            ->where('supplier_id', $request->user()->getKey())
            ->with(['category', 'brand', 'media'])
            ->orderByDesc('id')
            ->paginate(15);

        return view('catalog::panel.products', [
            'title' => 'محصولات من',
            'panel' => 'supplier',
            'products' => $list,
            'priceRows' => $this->prices->allForMany($list->items()),
            'stock' => $this->stock->availableByProduct($this->ids($list->items())),
        ]);
    }

    public function create(Request $request): View
    {
        $category = $this->categoryFrom($request);
        $attributes = $category === null ? collect() : $category->attributes;

        return view('catalog::products.form', [
            'product' => null,
            'categories' => Category::selectOptions(),
            'brands' => Brand::query()->orderBy('name_fa')->get(),
            'category' => $category,
            'attributes' => $attributes,
            'attributeValues' => collect(),
            'priceRows' => [],
            'stock' => 0,
            'suppliers' => collect(),
            'action' => route('supplier.products.store'),
            'panel' => 'supplier',
            'title' => 'محصول جدید',
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $files = array_values((array) $request->file('images', []));
        $this->assertUploadsValid($files);

        $product = $this->products->create($request->user(), $request->validated());

        if ($files !== []) {
            $this->images->storeMany($product, $files);
        }

        return redirect()
            ->route('supplier.products.edit', $product)
            ->with('status', 'محصول ثبت شد.');
    }

    /** @param  array<int, UploadedFile>  $files */
    private function assertUploadsValid(array $files): void
    {
        foreach ($files as $index => $file) {
            $error = $this->images->validationError($file);

            if ($error !== null) {
                throw ValidationException::withMessages(['images.'.$index => $error]);
            }
        }
    }

    public function edit(Request $request, Product $product): View
    {
        $this->assertOwned($request, $product);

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
            'suppliers' => collect(),
            'action' => route('supplier.products.update', $product),
            'panel' => 'supplier',
            'title' => 'ویرایش محصول',
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $this->assertOwned($request, $product);

        $this->products->update($product, $request->validated());

        return redirect()
            ->route('supplier.products.edit', $product)
            ->with('status', 'محصول به‌روزرسانی شد.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwned($request, $product);

        $this->products->archive($product);

        return redirect()
            ->route('supplier.products.index')
            ->with('status', 'محصول بایگانی شد.');
    }

    private function assertOwned(Request $request, Product $product): void
    {
        abort_unless($product->supplier_id === $request->user()?->getKey(), 404);
    }

    private function categoryFrom(Request $request): ?Category
    {
        $id = $request->query('category');

        return $id === null ? null : Category::query()->find((int) $id);
    }

    /**
     * @param  array<int, Product>  $products
     * @return array<int, int>
     */
    private function ids(array $products): array
    {
        return array_map(static fn (Product $product): int => (int) $product->getKey(), $products);
    }
}
