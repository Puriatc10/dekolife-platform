<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Identity\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Week 2 of the MVP scope: «PWA installs and caches static assets, never quotes/API money data»
 * (پیوست ۸ بندهای ۲، ۴، ۵ و ۶).
 *
 * The manifest and the worker are static files in `public/`, so the tests read them from disk and
 * assert the rules that matter: every declared icon exists at its declared size, the worker's
 * allow-list is the static bundle and the icons, and documents/API responses never enter a cache.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('declares an installable manifest whose icons exist at the declared sizes', function (): void {
    $path = resource_path('pwa/manifest.webmanifest');

    expect(is_file($path))->toBeTrue('فایل manifest پیدا نشد.');

    $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

    // Served with the JSON manifest type; the extension is not in the web server's mime table,
    // so a static file came back as octet-stream and a browser ignored it.
    $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('content-type', 'application/manifest+json; charset=utf-8')
        ->assertJsonPath('start_url', '/')
        ->assertJsonPath('display', 'standalone');

    expect($manifest['name'])->not->toBeEmpty()
        ->and($manifest['short_name'])->not->toBeEmpty()
        ->and($manifest['start_url'])->toBe('/')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['dir'])->toBe('rtl')
        ->and($manifest['icons'])->toHaveCount(3);

    $purposes = [];

    foreach ($manifest['icons'] as $icon) {
        $file = public_path(ltrim((string) $icon['src'], '/'));

        expect(is_file($file))->toBeTrue("آیکون {$icon['src']} وجود ندارد.");

        [$width, $height] = getimagesize($file);

        expect($width.'x'.$height)->toBe($icon['sizes']);
        $purposes[] = $icon['purpose'];
    }

    // Both a normal and a maskable icon: without the maskable one Android crops the logo.
    expect($purposes)->toContain('any', 'maskable');
});

it('caches the static bundle only and never api, money or document responses', function (): void {
    $worker = (string) file_get_contents(public_path('sw.js'));

    expect($worker)->not->toBeEmpty();

    preg_match('/const CACHEABLE_PREFIXES = \[(.*?)\];/s', $worker, $prefixes);
    preg_match('/const NEVER_CACHE = \[(.*?)\];/s', $worker, $never);
    preg_match('/const PRECACHE = \[(.*?)\];/s', $worker, $precache);

    expect($prefixes)->not->toBeEmpty('فهرست مسیرهای قابل کش در sw.js تعریف نشده است.')
        ->and($never)->not->toBeEmpty();

    preg_match_all("/'([^']+)'/", $prefixes[1], $cacheable);

    // The allow-list is exactly the built assets and the icons — nothing else can be cached.
    expect($cacheable[1])->toBe(['/build/', '/icons/']);

    preg_match_all("/'([^']+)'/", $never[1], $refused);

    foreach (['/api/', '/livewire', '/checkout', '/payment'] as $money) {
        expect($refused[1])->toContain($money);
    }

    // Nothing that could carry a price is precached, and HTML is never stored.
    expect(strtolower($precache[1]))->not->toContain('/api')
        ->and($precache[1])->not->toContain('/prices')
        ->and($worker)->not->toContain('text/html');

    // A navigation bypasses the worker: the document always comes from the server.
    expect($worker)->toContain("request.mode === 'navigate'");
});

it('links the manifest and registers the worker on the storefront and in the panels', function (): void {
    $this->get('/catalog')
        ->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('/manifest.webmanifest', false)
        ->assertSee("serviceWorker.register('/sw.js')", false);

    $consumer = User::factory()->create(['must_change_password' => false]);
    $consumer->assignRole(RoleCode::Consumer);

    $this->actingAs($consumer)
        ->withSession(['active_role_code' => RoleCode::Consumer->value])
        ->get('/account')
        ->assertOk()
        ->assertSee('/manifest.webmanifest', false)
        ->assertSee('serviceWorker', false);
});
