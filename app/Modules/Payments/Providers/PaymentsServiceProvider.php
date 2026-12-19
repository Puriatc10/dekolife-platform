<?php

declare(strict_types=1);

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Infrastructure\Gateway\FakeGateway;
use App\Shared\Modules\ModuleServiceProvider;

/**
 * Payments owns `pay_*`. One driver is active (`config/payments.php`), and the fake driver is
 * a singleton so the demo route and a test mutate the same simulator instance.
 */
final class PaymentsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeGateway::class);
    }

    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();
        $this->loadApiRoutes();
    }
}
