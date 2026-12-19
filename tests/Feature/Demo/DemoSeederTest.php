<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Pricing\Application\PriceResolver;
use App\Shared\Attribution\MarketerAttribution;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('refuses to seed the demo dataset in production', function (): void {
    $previous = app()->environment();
    app()['env'] = 'production';

    try {
        expect(static fn () => (new DemoSeeder)->run())
            ->toThrow(RuntimeException::class, 'production');
    } finally {
        app()['env'] = $previous;
    }
});

it('seeds the Persian demo catalogue, accounts, prices, stock and points idempotently', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $emails = [
        'admin@dekolife.test' => RoleCode::Admin,
        'store@dekolife.test' => RoleCode::Store,
        'supplier@dekolife.test' => RoleCode::Supplier,
        'supplier2@dekolife.test' => RoleCode::Supplier,
        'marketer@dekolife.test' => RoleCode::Marketer,
        'consumer@dekolife.test' => RoleCode::Consumer,
    ];

    foreach ($emails as $email => $role) {
        $user = User::query()->where('email', $email)->first();

        expect($user)->not->toBeNull()
            ->and($user->hasRole($role))->toBeTrue()
            ->and($user->needsPasswordChange())->toBeFalse();
    }

    expect(Category::query()->count())->toBe(5)
        ->and(Product::query()->where('status', Product::STATUS_PUBLISHED)->count())->toBe(15);

    $product = Product::query()->where('sku', 'DEMO-1001')->firstOrFail();
    $resolver = app(PriceResolver::class);

    expect($resolver->for($product, RoleCode::Consumer)?->finalAmount->toToman())->toBe(1_250_000)
        ->and($resolver->for($product, RoleCode::Store)?->finalAmount->toToman())->toBe(1_080_000)
        ->and($product->media()->count())->toBe(1)
        ->and($product->media()->firstOrFail()->url)->toStartWith('/demo/products/')
        ->and(app(StockService::class)->availableFor((int) $product->getKey()))->toBe(120);

    $store = User::query()->where('email', 'store@dekolife.test')->firstOrFail();
    $consumer = User::query()->where('email', 'consumer@dekolife.test')->firstOrFail();
    $marketer = User::query()->where('email', 'marketer@dekolife.test')->firstOrFail();
    $ledger = app(PointsLedger::class);

    expect($ledger->balanceFor($store))->toBe(120)
        ->and($ledger->balanceFor($consumer))->toBe(45)
        ->and($marketer->referral_code)->toBe(DemoSeeder::MARKETER_CODE)
        ->and(app(MarketerAttribution::class)->linkFor($marketer))->toEndWith('/r/'.DemoSeeder::MARKETER_CODE)
        ->and((int) $store->referred_by_marketer_id)->toBe((int) $marketer->getKey())
        ->and(MerchantProfile::query()->where('user_id', $store->getKey())->where('type', 'store')->value('status'))
        ->toBe(MerchantProfile::STATUS_APPROVED);
});
