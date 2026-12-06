<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Application\CategoryService;
use App\Modules\Catalog\Application\ProductService;
use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use Illuminate\Support\Str;

/**
 * Fixtures for the catalog tests.
 *
 * They go through the real application services where a service owns an invariant (category
 * paths, product prices/stock), so a test cannot create a state the product form could not.
 * The random suffix keeps slugs/SKUs unique without a factory per table.
 */
function catalogSupplier(string $mobile = '09121230001', string $name = 'تأمین‌کنندهٔ نمونه'): User
{
    $user = User::factory()->create(['mobile' => $mobile, 'name' => $name, 'must_change_password' => false]);
    $user->assignRole(RoleCode::Supplier);

    return $user;
}

function catalogConsumer(array $roles = [RoleCode::Consumer], string $mobile = '09121230002', string $name = 'مشتری نمونه'): User
{
    $user = User::factory()->create(['mobile' => $mobile, 'name' => $name, 'must_change_password' => false]);

    foreach ($roles as $role) {
        $user->assignRole($role);
    }

    return $user;
}

function catalogCategory(?string $slug = null, ?Category $parent = null, string $name = 'دستهٔ نمونه'): Category
{
    $slug ??= 'cat-'.Str::lower(Str::random(6));

    return app(CategoryService::class)->create([
        'parent_id' => $parent?->getKey(),
        'slug' => $slug,
        'name_fa' => $name,
    ]);
}

function catalogAttribute(Category $category, string $code, string $type = Attribute::TYPE_NUMBER, array $extra = []): Attribute
{
    return Attribute::query()->create(array_merge([
        'category_id' => $category->getKey(),
        'code' => $code,
        'label_fa' => 'ویژگی '.$code,
        'type' => $type,
        'is_filterable' => true,
        'is_required' => false,
    ], $extra));
}

function catalogBrand(?string $slug = null, string $name = 'برند نمونه'): Brand
{
    return Brand::query()->create([
        'slug' => $slug ?? 'brand-'.Str::lower(Str::random(6)),
        'name_fa' => $name,
        'is_active' => true,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @param  array<string, array{amount: int, discount_percent?: int}>  $prices
 * @param  array<string, mixed>  $attributes
 */
function catalogProduct(
    User $supplier,
    array $overrides = [],
    array $prices = ['consumer' => ['amount' => 1_000_000]],
    int $stock = 10,
    ?Category $category = null,
    array $attributes = [],
): Product {
    $category ??= catalogCategory();

    $payload = array_merge([
        'category_id' => $category->getKey(),
        'sku' => 'SKU-'.Str::upper(Str::random(8)),
        'name' => 'محصول نمونه '.Str::lower(Str::random(4)),
        'status' => Product::STATUS_PUBLISHED,
        'prices' => $prices,
        'stock' => $stock,
        'attributes' => $attributes,
    ], $overrides);

    $product = app(ProductService::class)->create($supplier, $payload);

    // Ratings come from reviews (Phase 7), not the product form, so they are not fillable;
    // a fixture that needs them sets them explicitly.
    $rating = array_intersect_key($overrides, array_flip(['rating_avg', 'rating_count']));

    if ($rating !== []) {
        $product->forceFill($rating)->save();
    }

    return $product->refresh();
}
