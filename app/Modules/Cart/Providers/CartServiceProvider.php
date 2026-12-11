<?php

declare(strict_types=1);

namespace App\Modules\Cart\Providers;

use App\Shared\Modules\ModuleServiceProvider;

/**
 * Cart owns `crt_*`. Week 3 is backend-only, so the module exposes API routes and no views.
 */
final class CartServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadApiRoutes();
    }
}
