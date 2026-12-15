<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Providers;

use App\Modules\Loyalty\Application\OrderPoints;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Shared\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

/**
 * Loyalty owns the points ledger (`loy_`) and the 4 %/5 % tier that reads it. `OrderPaid`
 * credits amount-based points once per paid order.
 */
final class LoyaltyServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadApiRoutes();

        Event::listen(OrderPaid::class, [OrderPoints::class, 'credit']);
    }
}
