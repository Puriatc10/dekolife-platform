<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Providers;

use App\Modules\Catalog\Console\Commands\ImportCatalogCommand;
use App\Shared\Modules\ModuleServiceProvider;

final class CatalogServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();
        $this->loadApiRoutes();

        $this->commands([ImportCatalogCommand::class]);
    }
}
