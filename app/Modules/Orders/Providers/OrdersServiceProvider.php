<?php

declare(strict_types=1);

namespace App\Modules\Orders\Providers;

use App\Modules\Orders\Console\Commands\ExpireUnpaidOrdersCommand;
use App\Shared\Modules\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Orders owns `ord_*`. No web UI ships in this slice, so only the API routes and the expiry
 * scheduler are registered.
 */
final class OrdersServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();
        $this->loadApiRoutes();

        $this->commands([ExpireUnpaidOrdersCommand::class]);

        // ADR-0013 §6: `orders:expire-unpaid` runs every minute without overlapping.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(ExpireUnpaidOrdersCommand::class)
                ->everyMinute()
                ->withoutOverlapping();
        });
    }
}
