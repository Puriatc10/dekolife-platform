<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Providers;

use App\Modules\Catalog\Console\Commands\ImportCatalogCommand;
use App\Modules\Catalog\Console\Commands\PruneOrphanMediaCommand;
use App\Shared\Modules\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class CatalogServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();
        $this->loadApiRoutes();

        $this->commands([ImportCatalogCommand::class, PruneOrphanMediaCommand::class]);

        // Gallery uploads are the expensive paths (decode + three GD encodes per file): cap
        // them per account/address so a supplier or admin cannot flood the disk.
        RateLimiter::for('product-media', static function (Request $request): Limit {
            $key = $request->user() === null
                ? 'guest|'.$request->ip()
                : (string) $request->user()->getAuthIdentifier();

            return Limit::perMinute(20)->by($key);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PruneOrphanMediaCommand::class)
                ->daily()
                ->withoutOverlapping();
        });
    }
}
