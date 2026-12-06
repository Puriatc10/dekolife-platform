<?php

declare(strict_types=1);

namespace App\Modules\Admin\Providers;

use App\Shared\Modules\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class AdminServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        $this->loadModuleMigrations();
        $this->loadModuleViews();
        $this->loadWebRoutes();

        // The 2FA challenge is the one unauthenticated-code endpoint an attacker can hammer;
        // cap it per account *and* per address so neither a shared office IP nor a distributed
        // attempt against one account gets a free run (پیوست ۹ بند ۳, brute-force protection).
        RateLimiter::for('admin-2fa', static function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(5)->by(
                ($user === null ? 'guest' : (string) $user->getAuthIdentifier()).'|'.$request->ip(),
            );
        });
    }
}
