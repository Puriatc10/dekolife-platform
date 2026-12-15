<?php

declare(strict_types=1);

use App\Modules\Merchants\Http\Controllers\MarketerCommissionController;
use App\Modules\Merchants\Http\Controllers\MarketerReferralController;
use App\Modules\Merchants\Http\Controllers\MerchantProfileController;
use App\Modules\Merchants\Http\Controllers\ReferralController;
use Illuminate\Support\Facades\Route;

/*
 * Store/supplier onboarding (پیوست ۳ ۳-۱/۳-۴).
 *
 * Any signed-in user may submit a profile — a customer who owns a shop applies from their own
 * account — but the role that opens the store panel is only granted by an admin approval, so
 * these routes deliberately do *not* require the store role they lead to.
 */

// The marketer link/QR target (پیوست ۵ بند ۱). Public on purpose: the visitor who scans a QR is
// not signed in yet, and the code is resolved against live marketer accounts only.
Route::middleware(['web'])
    ->get('r/{code}', [ReferralController::class, 'capture'])
    ->name('referral.capture');

Route::middleware(['web', 'auth', 'password.changed'])
    ->name('merchant.')
    ->group(function (): void {
        Route::get('merchant/profiles', [MerchantProfileController::class, 'index'])->name('profiles.index');
        Route::get('merchant/profiles/new', [MerchantProfileController::class, 'create'])->name('profiles.create');
        Route::post('merchant/profiles', [MerchantProfileController::class, 'store'])->name('profiles.store');
    });

// The marketer's own link/QR page. `active-role:marketer` keeps it inside the marketer panel:
// a consumer account cannot open it by guessing the URL, and a marketer with another active
// role is sent to their own panel first (ADR-0007).
Route::middleware(['web', 'auth', 'password.changed', 'active-role:marketer'])
    ->get('marketer/referral', [MarketerReferralController::class, 'show'])
    ->name('marketer.referral');

// The marketer's own commission records (پیوست ۶ بند ۳). Ownership is scoped in the query,
// so another marketer's record is a 404.
Route::middleware(['web', 'auth', 'password.changed', 'active-role:marketer'])
    ->name('marketer.commissions.')
    ->group(function (): void {
        Route::get('marketer/commissions', [MarketerCommissionController::class, 'index'])
            ->name('index');
        Route::get('marketer/commissions/{commission}', [MarketerCommissionController::class, 'show'])
            ->whereNumber('commission')
            ->name('show');
    });
