<?php

declare(strict_types=1);

namespace App\Modules\Cart\Providers;

use App\Shared\Modules\ModuleServiceProvider;

/**
 * Cart owns `crt_*`. The buyer API and the session-authenticated cart screens share the
 * same `CartService` quote; neither accepts an amount from the client.
 */
final class CartServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();
        $this->loadApiRoutes();
    }
}
