<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Auth;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Identity\Application\OtpService;
use App\Modules\Identity\Domain\Exceptions\OtpException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Customer login with a mobile one-time code (REQ-IAM-001).
 *
 * Accounts registered by OTP have no password the customer knows, so this is their ordinary
 * way in. Both branches of the request step — known and unknown number — answer with the same
 * message, and the per-number request budget fires before the account lookup, so the form is
 * never an account-enumeration oracle. The admin second-factor gate is untouched.
 */
final class OtpLoginController
{
    private const SESSION_MOBILE = 'login.otp.mobile';

    private const PURPOSE = 'web_login';

    public function __construct(
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    public function showRequest(): View
    {
        return view('identity::auth.login-otp');
    }

    public function requestCode(Request $request): RedirectResponse
    {
        $mobile = $this->otp->normaliseMobile((string) $request->input('mobile', ''));

        if (! OtpService::isValidMobile($mobile)) {
            throw ValidationException::withMessages(['mobile' => 'شماره موبایل وارد‌شده معتبر نیست.']);
        }

        $minuteKey = 'web-login-otp|'.$mobile;
        $dayKey = 'web-login-otp-day|'.$mobile;

        $wait = max(
            RateLimiter::tooManyAttempts($minuteKey, 1) ? RateLimiter::availableIn($minuteKey) : 0,
            RateLimiter::tooManyAttempts($dayKey, 10) ? RateLimiter::availableIn($dayKey) : 0,
        );

        if ($wait > 0) {
            throw ValidationException::withMessages([
                'mobile' => 'تعداد درخواست‌های کد ورود بیش از حد مجاز است. لطفاً کمی بعد تلاش کنید.',
            ]);
        }

        RateLimiter::hit($minuteKey, 60);
        RateLimiter::hit($dayKey, 86_400);

        $user = User::query()->where('mobile', $mobile)->where('is_active', true)->first();

        if ($user !== null) {
            try {
                $this->otp->issue($mobile, self::PURPOSE);
            } catch (OtpException $e) {
                throw ValidationException::withMessages(['mobile' => $e->messageFa()]);
            }

            $this->audit->log('identity.login.otp_requested', [], $user);
        }

        $request->session()->put(self::SESSION_MOBILE, $mobile);

        return redirect()->route('login.otp.verify')
            ->with('status', 'اگر این شماره ثبت شده باشد، کد ورود برای آن پیامک شد.');
    }

    public function showVerify(Request $request): View|RedirectResponse
    {
        $mobile = $request->session()->get(self::SESSION_MOBILE);

        if (! is_string($mobile)) {
            return redirect()->route('login.otp');
        }

        return view('identity::auth.login-otp-verify', ['mobile' => $mobile]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $mobile = $request->session()->get(self::SESSION_MOBILE);

        if (! is_string($mobile)) {
            return redirect()->route('login.otp');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $user = User::query()->where('mobile', $mobile)->where('is_active', true)->first();

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'کد وارد‌شده نادرست است.']);
        }

        try {
            $this->otp->verify($mobile, self::PURPOSE, (string) $data['code']);
        } catch (OtpException $e) {
            throw ValidationException::withMessages(['code' => $e->messageFa()]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(self::SESSION_MOBILE);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $this->audit->log('identity.login', ['method' => 'otp'], $user);

        if ($user->needsPasswordChange()) {
            return redirect()->route('password.change');
        }

        return redirect()->route('panel.redirect');
    }
}
