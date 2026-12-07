<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TrustProxies with the proxy list read from `config('trustedproxy.proxies')` — i.e. from
 * `TRUSTED_PROXIES` — at request time.
 *
 * Laravel's own middleware does fall back to that config key, but the fallback is an
 * implementation detail and the value must not depend on it: registering `at:` in
 * bootstrap/app.php cannot work, because that callback runs while the HTTP kernel is being
 * resolved, before the LoadConfiguration bootstrapper has run. Reading it here is the only
 * place where .env, config cache and real process environment all agree.
 *
 * With no value configured the parent's default stands: no proxy is trusted, and
 * `X-Forwarded-For` from anyone is ignored.
 */
final class TrustConfiguredProxies extends TrustProxies
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('trustedproxy.proxies');

        if (is_array($configured) || is_string($configured)) {
            $this->proxies = $configured;
        }

        return parent::handle($request, $next);
    }
}
