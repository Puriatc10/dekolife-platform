<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Admin\Http\Middleware\EnsureAdminTwoFactor;
use App\Modules\Catalog\Domain\Models\Attribute;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * The admin's full control of the catalog: the category tree (depth, deletion guard), attribute
 * definitions, brand guard, and creating a product on behalf of a supplier with prices,
 * attributes, media and stock in one save (REQ-CAT-003/005/006).
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);

    /** @var User $admin */
    $admin = User::factory()->create(['email' => 'catalog-admin@dekolife.test', 'must_change_password' => false]);
    $admin->assignRole(RoleCode::Admin);

    $this->admin = $admin;
    $this->supplier = catalogSupplier('09121230081');
});

function asCatalogAdmin(User $admin): User
{
    test()->actingAs($admin)->withSession([
        'active_role_code' => RoleCode::Admin->value,
        EnsureAdminTwoFactor::SESSION_KEY => true,
    ]);

    return $admin;
}

it('creates a three-level category tree and refuses a fourth level', function (): void {
    asCatalogAdmin($this->admin);

    $this->post('/admin/catalog/categories', ['name_fa' => 'سطح یک', 'slug' => 'lvl-1', 'is_active' => 1])->assertRedirect();
    $root = Category::query()->where('slug', 'lvl-1')->firstOrFail();

    $this->post('/admin/catalog/categories', ['name_fa' => 'سطح دو', 'slug' => 'lvl-2', 'parent_id' => $root->id, 'is_active' => 1]);
    $child = Category::query()->where('slug', 'lvl-2')->firstOrFail();

    $this->post('/admin/catalog/categories', ['name_fa' => 'سطح سه', 'slug' => 'lvl-3', 'parent_id' => $child->id, 'is_active' => 1]);
    $grandchild = Category::query()->where('slug', 'lvl-3')->firstOrFail();

    expect($grandchild->depth)->toBe(2)
        ->and($grandchild->path)->toBe($root->path.$child->id.'/'.$grandchild->id.'/');

    $this->post('/admin/catalog/categories', ['name_fa' => 'سطح چهار', 'slug' => 'lvl-4', 'parent_id' => $grandchild->id, 'is_active' => 1])
        ->assertSessionHasErrors('name_fa');

    expect(Category::query()->where('slug', 'lvl-4')->exists())->toBeFalse();
});

it('refuses to delete a category that still has products', function (): void {
    $category = catalogCategory('used-category', null, 'دستهٔ دارای محصول');
    catalogProduct($this->supplier, ['name' => 'محصول در دسته'], category: $category);

    asCatalogAdmin($this->admin);

    $this->delete('/admin/catalog/categories/'.$category->id)
        ->assertSessionHasErrors('category');

    expect(Category::query()->whereKey($category->id)->exists())->toBeTrue();
});

it('refuses to delete a brand that is used by a product', function (): void {
    $brand = catalogBrand('used-brand', 'برند استفاده‌شده');
    catalogProduct($this->supplier, ['name' => 'محصول با برند', 'brand_id' => $brand->id]);

    asCatalogAdmin($this->admin);

    $this->delete('/admin/catalog/brands/'.$brand->id)->assertSessionHasErrors('brand');

    expect($brand->fresh())->not->toBeNull();
});

it('persists the product payload in every table', function (): void {
    $category = catalogCategory('admin-two', null, 'دستهٔ دوم');
    catalogAttribute($category, 'thickness', Attribute::TYPE_NUMBER, ['is_required' => true]);
    $brand = catalogBrand('admin-brand-2', 'برند دوم');

    asCatalogAdmin($this->admin);

    $this->post('/admin/catalog/products', [
        'supplier_id' => $this->supplier->id,
        'category_id' => $category->id,
        'brand_id' => $brand->id,
        'sku' => 'ADMIN-SKU-2',
        'slug' => 'admin-product-2',
        'name' => 'محصول دوم ادمین',
        'status' => Product::STATUS_PUBLISHED,
        'prices' => ['consumer' => ['amount' => 900_000], 'store' => ['amount' => 800_000]],
        'attributes' => ['thickness' => '8'],
        'media' => [['type' => 'image', 'url' => 'https://cdn.example.test/admin-2.jpg']],
        'specs' => [['label' => 'جنس', 'value' => 'PVC']],
        'stock' => 11,
    ])->assertRedirect();

    $product = Product::query()->where('sku', 'ADMIN-SKU-2')->firstOrFail();

    expect($product->supplier_id)->toBe($this->supplier->id)
        ->and($product->brand_id)->toBe($brand->id)
        ->and($product->media()->count())->toBe(1)
        ->and($product->specs()->count())->toBe(1)
        ->and($product->attributeValues()->count())->toBe(1)
        ->and(DB::table('pri_product_prices')->where('product_id', $product->id)->count())->toBe(2)
        ->and(DB::table('stk_stock_items')->where('product_id', $product->id)->value('on_hand'))->toBe(11);
});

it('blocks a save when a required attribute is missing', function (): void {
    $category = catalogCategory('admin-three', null, 'دستهٔ سوم');
    catalogAttribute($category, 'thickness', Attribute::TYPE_NUMBER, ['is_required' => true]);

    asCatalogAdmin($this->admin);

    $this->post('/admin/catalog/products', [
        'supplier_id' => $this->supplier->id,
        'category_id' => $category->id,
        'sku' => 'ADMIN-SKU-3',
        'name' => 'محصول بدون ویژگی',
        'status' => Product::STATUS_DRAFT,
        'prices' => ['consumer' => ['amount' => 100_000]],
        'stock' => 1,
    ])->assertSessionHasErrors('attributes.thickness');

    expect(Product::query()->where('sku', 'ADMIN-SKU-3')->exists())->toBeFalse();
});

it('requires the default level price', function (): void {
    $category = catalogCategory('admin-four', null, 'دستهٔ چهارم');

    asCatalogAdmin($this->admin);

    $this->post('/admin/catalog/products', [
        'supplier_id' => $this->supplier->id,
        'category_id' => $category->id,
        'sku' => 'ADMIN-SKU-4',
        'name' => 'محصول بدون قیمت',
        'status' => Product::STATUS_DRAFT,
        'prices' => ['store' => ['amount' => 100_000]],
        'stock' => 1,
    ])->assertSessionHasErrors('prices.consumer.amount');

    expect(Product::query()->where('sku', 'ADMIN-SKU-4')->exists())->toBeFalse();
});
