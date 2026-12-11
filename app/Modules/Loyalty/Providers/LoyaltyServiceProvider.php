<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Providers;

use App\Shared\Modules\ModuleServiceProvider;

/**
 * Loyalty owns the points ledger (`loy_`). Week 3 only needs the balance that decides the
 * 4 %/5 % tier; accrual on a paid invoice, vesting and clawback arrive with the payment slice.
 */
final class LoyaltyServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
    }
}
