<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Providers;

use App\Modules\Merchants\Application\CommissionLedger;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Shared\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

final class MerchantsServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();

        Event::listen(OrderPaid::class, [CommissionLedger::class, 'credit']);
    }
}
