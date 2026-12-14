<?php

use App\Modules\Admin\Providers\AdminServiceProvider;
use App\Modules\Cart\Providers\CartServiceProvider;
use App\Modules\Catalog\Providers\CatalogServiceProvider;
use App\Modules\Identity\Providers\IdentityServiceProvider;
use App\Modules\Inventory\Providers\InventoryServiceProvider;
use App\Modules\Loyalty\Providers\LoyaltyServiceProvider;
use App\Modules\Merchants\Providers\MerchantsServiceProvider;
use App\Modules\Notifications\Providers\NotificationsServiceProvider;
use App\Modules\Orders\Providers\OrdersServiceProvider;
use App\Modules\Payments\Providers\PaymentsServiceProvider;
use App\Modules\Pricing\Providers\PricingServiceProvider;
use App\Modules\Users\Providers\UsersServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,

    // Modules register their own routes, migrations, views and bindings; the order is the
    // dependency order of docs/architecture/modular-monolith.md.
    NotificationsServiceProvider::class,
    UsersServiceProvider::class,
    IdentityServiceProvider::class,
    MerchantsServiceProvider::class,
    CatalogServiceProvider::class,
    PricingServiceProvider::class,
    InventoryServiceProvider::class,
    LoyaltyServiceProvider::class,
    CartServiceProvider::class,
    OrdersServiceProvider::class,
    PaymentsServiceProvider::class,
    AdminServiceProvider::class,
];
