<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Providers;

use App\Shared\Modules\ModuleServiceProvider;

/**
 * Pricing owns `pri_product_prices` and the resolver (ADR-0011). It has no routes of its own:
 * the storefront and the admin form are the surfaces that display a resolved price.
 */
final class PricingServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
    }
}
