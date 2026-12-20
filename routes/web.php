<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

/*
 * Web routes.
 *
 * Module routes are registered by each module's service provider (see
 * `app/Modules/<Module>/routes/web.php`) and are grouped here by area as the phases
 * land. Only framework-level and public entry points live in this file.
 */

Route::get('/health', HealthController::class)->name('health');

// Installable-PWA manifest. A route, not a static file: the web server's mime table has no
// entry for `.webmanifest`, and a manifest served as octet-stream is ignored by browsers.
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');

Route::get('/', HomeController::class)->name('home');
