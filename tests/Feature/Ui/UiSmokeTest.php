<?php

declare(strict_types=1);

use App\Modules\Admin\Http\Middleware\EnsureAdminTwoFactor;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('renders every public storefront and auth page with 200, RTL Persian, and self-hosted Vazirmatn', function (): void {
    $supplier = catalogSupplier('09121990001', 'تأمین‌کننده تست');
    $category = catalogCategory('ui-cat', null, 'دسته تست');
    $product = catalogProduct($supplier, ['name' => 'محصول تست رابط'], ['consumer' => ['amount' => 500_000]], 5, $category);

    $uris = [
        '/',
        '/catalog',
        '/catalog/'.$category->slug,
        '/products/'.$product->slug,
        '/compare',
        '/login',
        '/login/otp',
        '/register',
        '/password/forgot',
    ];

    foreach ($uris as $uri) {
        $this->get($uri)
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('vazirmatn-arabic.woff2', false)
            ->assertDontSee('fonts.bunny.net', false)
            ->assertDontSee('fonts.googleapis.com', false);
    }
});

it('renders every authenticated panel page with 200 and a visible logout button', function (): void {
    $consumer = catalogConsumer([RoleCode::Consumer], '09121990002', 'خریدار تست');
    $store = catalogConsumer([RoleCode::Store], '09121990003', 'فروشگاه تست');
    $supplier = catalogSupplier('09121990004', 'تأمین‌کننده پنل');
    $marketer = catalogConsumer([RoleCode::Marketer], '09121990005', 'بازاریاب تست');
    $admin = catalogConsumer([RoleCode::Admin], '09121990006', 'مدیر تست');

    foreach ([$consumer, $store, $supplier, $marketer, $admin] as $user) {
        $user->forceFill(['must_change_password' => false])->save();
    }

    $cases = [
        [$consumer, ['active_role_code' => 'consumer'], ['/account', '/account/orders', '/cart', '/account/profile', '/merchant/profiles']],
        [$store, ['active_role_code' => 'store'], ['/store', '/store/orders', '/cart']],
        [$supplier, ['active_role_code' => 'supplier'], ['/supplier', '/supplier/sub-orders', '/supplier/products', '/supplier/products/create']],
        [$marketer, ['active_role_code' => 'marketer'], ['/marketer', '/marketer/referral', '/marketer/commissions']],
        [$admin, ['active_role_code' => 'admin', EnsureAdminTwoFactor::SESSION_KEY => true], [
            '/admin',
            '/admin/merchants',
            '/admin/users',
            '/admin/orders',
            '/admin/sub-orders',
            '/admin/payments',
            '/admin/refunds',
            '/admin/counters',
            '/admin/catalog/categories',
            '/admin/catalog/brands',
            '/admin/catalog/products',
        ]],
    ];

    foreach ($cases as [$user, $session, $uris]) {
        foreach ($uris as $uri) {
            $this->actingAs($user)
                ->withSession($session)
                ->get($uri)
                ->assertOk()
                ->assertSee('dir="rtl"', false)
                ->assertSee(route('logout'), false);
        }
    }
});

it('renders Persian 404 and 403 error pages', function (): void {
    $this->get('/non-existent-ui-smoke-route')
        ->assertNotFound()
        ->assertSee('۴۰۴')
        ->assertSee('صفحهٔ مورد نظر پیدا نشد');

    $consumer = catalogConsumer([RoleCode::Consumer], '09121990007', 'خریدار محدود');
    $consumer->forceFill(['must_change_password' => false])->save();

    $this->actingAs($consumer)
        ->withSession(['active_role_code' => 'consumer'])
        ->get('/admin')
        ->assertForbidden()
        ->assertSee('۴۰۳')
        ->assertSee('دسترسی مجاز نیست');
});
