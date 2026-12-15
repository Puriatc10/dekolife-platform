<?php

declare(strict_types=1);

use App\Modules\Loyalty\Http\Controllers\Api\PointsController;
use Illuminate\Support\Facades\Route;

/*
 * The buyer's own points (پیوست ۴ بند ۱، پیوست ۳ S2). Scoped to the token's user id: no
 * request parameter can name another account's ledger.
 */
Route::prefix('api/v1')
    ->name('api.v1.')
    ->middleware(['auth:sanctum', 'throttle:30,1'])
    ->get('points', PointsController::class)
    ->name('points.show');
