<?php

use App\Http\Middleware\TrustConfiguredProxies;
use App\Modules\Admin\Http\Middleware\EnsureAdminTwoFactor;
use App\Modules\Identity\Http\Middleware\EnsureActiveRole;
use App\Modules\Identity\Http\Middleware\EnsurePasswordIsChanged;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active-role' => EnsureActiveRole::class,
            'admin.2fa' => EnsureAdminTwoFactor::class,
            'password.changed' => EnsurePasswordIsChanged::class,
        ]);

        // Trusted reverse proxies (nginx, the client's load balancer, a CDN) are configured
        // with TRUSTED_PROXIES — comma-separated IPs/CIDRs, or `*` — parsed in
        // config/trustedproxy.php. The value cannot be read in this callback: it runs while
        // the kernel is resolved, before config/env are loaded, so `trustProxies(at: ...)`
        // here would silently trust nobody; the middleware reads it per request instead.
        // See docs/operations/trusted-proxies.md.
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
