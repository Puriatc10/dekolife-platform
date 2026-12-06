<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Trusted reverse proxies
|--------------------------------------------------------------------------
|
| Everything the application learns about a client address comes from the request's
| TRUSTED_PROXIES setting below. When the app sits behind nginx, the client's load balancer or
| a CDN, the socket address is the proxy's, so the real address has to be read from
| X-Forwarded-* — but only from a proxy we name here. Trusting a header from anyone lets any
| caller claim any IP, which defeats the login/OTP throttles and pollutes the audit trail
| (پیوست ۱ بند ۱۰, پیوست ۹ بند ۳).
|
| Value: comma-separated IPs or CIDRs, or `*` to trust every peer (only inside a private
| network where nothing can reach the app directly). Empty = trust nobody, read REMOTE_ADDR.
|
| This file is the env-driven source of truth: `bootstrap/app.php` registers the middleware
| but cannot read the value itself, because config is not loaded when that callback runs.
| See docs/operations/trusted-proxies.md.
|
*/

$raw = trim((string) env('TRUSTED_PROXIES', ''));

return [

    'proxies' => match (true) {
        $raw === '' => null,
        $raw === '*' => '*',
        default => array_values(array_filter(array_map('trim', explode(',', $raw)))),
    },

];
