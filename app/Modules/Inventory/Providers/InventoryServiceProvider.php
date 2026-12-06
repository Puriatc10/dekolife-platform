<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Providers;

use App\Shared\Modules\ModuleServiceProvider;

/**
 * Inventory owns warehouses, stock balances and the movement log (REQ-STK-001/002). No routes:
 * stock is edited from the supplier/admin product screen, through StockService.
 */
final class InventoryServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
    }
}
