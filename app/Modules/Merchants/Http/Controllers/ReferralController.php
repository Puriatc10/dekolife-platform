<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Http\Controllers;

use App\Shared\Attribution\MarketerAttribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The marketer share link and the QR that encodes it (پیوست ۵ بند ۱).
 *
 * A visitor lands on `/r/{code}`, the code is resolved against live marketer accounts (an
 * unknown or revoked code is simply ignored) and remembered in the session. A guest continues
 * to registration; a signed-in visitor goes straight to the store application form.
 */
final class ReferralController
{
    public function __construct(private readonly MarketerAttribution $attribution) {}

    public function capture(Request $request, string $code): RedirectResponse
    {
        $marketer = $this->attribution->remember($code);

        if ($marketer === null) {
            return redirect()->route('register')
                ->withErrors(['ref' => 'کد معرف نامعتبر است.']);
        }

        if ($request->user() !== null) {
            return redirect()->route('merchant.profiles.create', ['type' => 'store']);
        }

        return redirect()->route('register')
            ->with('status', 'شما با معرفی '.$marketer->name.' ثبت‌نام می‌کنید.');
    }
}
