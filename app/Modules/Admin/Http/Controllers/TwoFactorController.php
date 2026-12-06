<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Admin\Http\Middleware\EnsureAdminTwoFactor;
use App\Shared\Security\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * TOTP enrolment and challenge for the admin panel.
 *
 * A user with no stored secret gets one generated on first visit and must prove possession
 * of it before the session is marked verified — enrolment and challenge are the same
 * screen, which is what keeps a compromised password from being enough on its own.
 *
 * Brute force is answered twice: a per-user-per-IP route throttle (five a minute) and a
 * lockout that survives the throttle window (five failures in fifteen minutes). Both the
 * failure and the lockout reach the audit trail — a lockout nobody can see afterwards is not
 * a control (پیوست ۱ بند ۱۰).
 */
final class TwoFactorController
{
    /** Failed verifications before the challenge locks, per account + address. */
    public const MAX_FAILED_ATTEMPTS = 5;

    /** How long the lock lasts, in seconds. Longer than the route throttle's one minute. */
    public const LOCK_SECONDS = 900;

    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        $secret = $user->two_factor_secret === null
            ? null
            : Crypt::decryptString($user->two_factor_secret);

        if ($secret === null) {
            $secret = Totp::generateSecret();
            $user->forceFill(['two_factor_secret' => Crypt::encryptString($secret)])->save();

            $this->audit->log('admin.2fa.enrolled', [], $user);
        }

        $totp = new Totp($secret);

        return view('admin::2fa', [
            'provisioningUri' => $totp->provisioningUri((string) $user->email, (string) config('app.brand.en')),
            'secret' => $secret,
            'verified' => (bool) $user->two_factor_confirmed_at,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);

        /** @var User $user */
        $user = $request->user();
        $lockKey = $this->lockKey($request, $user);

        // Lockout first: a correct code must not open a session while the account is locked,
        // otherwise the control only slows the attacker down for one minute.
        if (RateLimiter::tooManyAttempts($lockKey, self::MAX_FAILED_ATTEMPTS)) {
            $this->audit->log('admin.2fa.blocked', [
                'retry_after' => RateLimiter::availableIn($lockKey),
            ], $user);

            return $this->locked($lockKey);
        }

        $secret = $user->two_factor_secret === null
            ? null
            : Crypt::decryptString($user->two_factor_secret);

        if ($secret === null) {
            return redirect()->route('admin.2fa.show')->withErrors(['code' => 'ابتدا ثبت‌نام دومرحله‌ای را کامل کنید.']);
        }

        if (! (new Totp($secret))->verify((string) $request->input('code'))) {
            $locked = $this->recordFailure($lockKey, 'admin.2fa.failed', $user);

            if ($locked) {
                return $this->locked($lockKey);
            }

            return redirect()->route('admin.2fa.show')->withErrors(['code' => 'کد وارد‌شده معتبر نیست.']);
        }

        RateLimiter::clear($lockKey);

        $request->session()->put(EnsureAdminTwoFactor::SESSION_KEY, true);
        $user->forceFill(['two_factor_confirmed_at' => $user->two_factor_confirmed_at ?? now()])->save();

        $this->audit->log('admin.2fa.verified', [], $user);

        return redirect()->route('admin.dashboard');
    }

    /**
     * Burn one attempt and audit it. Returns true when that attempt was the one that locked
     * the challenge, so the caller can answer with the lockout message instead of "wrong code".
     *
     * @param  array<string, mixed>  $changes
     */
    private function recordFailure(string $lockKey, string $event, User $user, array $changes = []): bool
    {
        RateLimiter::hit($lockKey, self::LOCK_SECONDS);

        $attempts = RateLimiter::attempts($lockKey);

        $this->audit->log($event, $changes + ['attempts' => $attempts], $user);

        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            $this->audit->log('admin.2fa.locked', [
                'attempts' => $attempts,
                'lock_seconds' => self::LOCK_SECONDS,
            ], $user);

            return true;
        }

        return false;
    }

    private function locked(string $lockKey): RedirectResponse
    {
        $minutes = (int) ceil(RateLimiter::availableIn($lockKey) / 60);

        return redirect()->route('admin.2fa.show')->withErrors([
            'code' => "تلاش‌های ناموفق بیش از حد مجاز است. {$minutes} دقیقهٔ دیگر دوباره تلاش کنید.",
        ]);
    }

    private function lockKey(Request $request, User $user): string
    {
        return 'admin-2fa-lock|'.$user->getAuthIdentifier().'|'.$request->ip();
    }
}
