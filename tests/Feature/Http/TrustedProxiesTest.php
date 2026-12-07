<?php

declare(strict_types=1);

use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Http\Request;

/*
 * The client address is what the login/2FA/OTP throttles and the audit trail key on, so the
 * only question this file answers is: whose X-Forwarded-For do we believe?
 *
 * The setting lives in config/trustedproxy.php (from TRUSTED_PROXIES); bootstrap/app.php
 * registers TrustConfiguredProxies in place of Laravel's middleware.
 */

function proxyHeaderRequest(string $peer = '127.0.0.1', string $forwardedFor = '203.0.113.9'): Request
{
    $request = Request::create('/health', 'GET', server: ['REMOTE_ADDR' => $peer]);
    $request->headers->set('X-Forwarded-For', $forwardedFor);

    return $request;
}

function ipAfterMiddleware(Request $request): ?string
{
    $seen = null;

    (new TrustConfiguredProxies)->handle($request, function (Request $inner) use (&$seen) {
        $seen = $inner->ip();

        return response('ok');
    });

    return $seen;
}

it('ignores a forwarded header when no proxy is trusted', function (): void {
    // The process default depends on the deployment (the local compose stack sets
    // TRUSTED_PROXIES=* for its private bridge), so the behaviour under test is configured
    // explicitly rather than assumed: with no trusted proxy, the header must be ignored.
    config(['trustedproxy.proxies' => null]);

    expect(ipAfterMiddleware(proxyHeaderRequest()))->toBe('127.0.0.1');
});

it('reads the client address from a configured proxy', function (): void {
    config(['trustedproxy.proxies' => ['127.0.0.1']]);

    expect(ipAfterMiddleware(proxyHeaderRequest()))->toBe('203.0.113.9');
});

it('ignores the header when it comes from an address that is not the proxy', function (): void {
    config(['trustedproxy.proxies' => ['10.0.0.1']]);

    expect(ipAfterMiddleware(proxyHeaderRequest(peer: '198.51.100.7')))->toBe('198.51.100.7');
});

it('supports a wildcard and CIDR entries', function (): void {
    config(['trustedproxy.proxies' => '*']);
    expect(ipAfterMiddleware(proxyHeaderRequest()))->toBe('203.0.113.9');

    config(['trustedproxy.proxies' => ['10.0.0.0/8']]);
    expect(ipAfterMiddleware(proxyHeaderRequest(peer: '10.1.2.3')))->toBe('203.0.113.9');
});
