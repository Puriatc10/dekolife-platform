<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * The PWA manifest (پیوست ۸ بند ۵).
 *
 * Served by the application rather than as a static file because the extension
 * `.webmanifest` is not in the web server's default mime table: nginx answered it with
 * `application/octet-stream`, which a browser refuses to treat as a manifest. Reading the JSON
 * from `resources/pwa` and setting the type here makes the response correct on any host.
 */
final class PwaController
{
    public function manifest(): Response
    {
        $path = resource_path('pwa/manifest.webmanifest');

        abort_unless(is_file($path), 404);

        return response((string) file_get_contents($path), 200, [
            'Content-Type' => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
