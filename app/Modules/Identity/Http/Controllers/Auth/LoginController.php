<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Auth;

use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Identity\Application\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Web login (REQ-IAM-001 for internal accounts).
 *
 * The password form accepts an email address or a registered mobile number. Every attempt is
 * rate-limited per identifier+IP, a successful login rotates the session id, and both outcomes
 * reach the audit trail — a login that is not audited cannot be part of an investigation
 * (پیوست ۱ بند ۱۰). Customers who registered by OTP sign in with a mobile code through
 * `OtpLoginController`; the admin second-factor gate on the admin routes is unchanged.
 */
final class LoginController
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OtpService $otp,
    ) {}

    public function show(): View
    {
        return view('identity::auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $field = $request->filled('email') || ! $request->filled('mobile') ? 'email' : 'mobile';

        $data = $request->validate([
            'email' => ['required_without:mobile', 'nullable', 'string', 'max:191'],
            'mobile' => ['required_without:email', 'nullable', 'string', 'max:32'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) ($data[$field] ?? ''));
        $isMobile = $field === 'mobile' || ! str_contains($identifier, '@');

        $identifier = $isMobile
            ? $this->otp->normaliseMobile($identifier)
            : Str::lower($identifier);

        $key = $identifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                $field => 'تلاش‌های ناموفق بیش از حد مجاز است. لطفاً چند دقیقه بعد تلاش کنید.',
            ]);
        }

        $credentials = [
            $isMobile ? 'mobile' : 'email' => $identifier,
            'password' => (string) $data['password'],
        ];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            $this->audit->log('identity.login.failed', ['identifier' => $identifier]);

            throw ValidationException::withMessages([
                $field => 'ایمیل یا شماره موبایل یا گذرواژه نادرست است.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        $user = $request->user();
        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('identity.login', [], $user);

        if ($user->needsPasswordChange()) {
            return redirect()->route('password.change');
        }

        return redirect()->route('panel.redirect');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->audit->log('identity.logout');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
