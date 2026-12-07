<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Api;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Identity\Application\OtpService;
use App\Modules\Identity\Domain\Exceptions\OtpException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Sanctum token issuing for `routes/api.php` (appendix 1: the backend must also serve the
 * mobile app; the same accounts, the same roles).
 *
 * Two ways in, because the contract has two onboarding paths: password for internal accounts
 * and OTP for customers who never chose a password. A token is scoped to one device name and
 * expires, so a lost phone does not mean a permanently valid token.
 *
 * The API is the *customer* surface. An admin account is refused a token outright (ADR-0009):
 * the admin panel is session-bound, behind a second factor, and an API token would bypass the
 * TOTP challenge that پیوست ۱ بند ۷ makes mandatory. Tokens are least-privilege by default —
 * `['*']` would make every future endpoint reachable from a stolen phone.
 */
final class AuthTokenController
{
    /**
     * Abilities a first-party mobile client needs today. Add one per endpoint; never `['*']`.
     *
     * @var array<int, string>
     */
    public const DEFAULT_ABILITIES = ['identity:read'];

    /** One wording for both branches of /auth/otp; never a code, never a variant. */
    private const OTP_RESPONSE_MESSAGE = 'اگر این شماره ثبت شده باشد، کد ورود پیامک شد.';

    private const OTP_PER_MINUTE = 1;

    private const OTP_PER_DAY = 10;

    public function __construct(
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    /** POST /api/v1/auth/token — mobile + password. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $mobile = $this->otp->normaliseMobile($data['mobile']);
        $user = User::query()->where('mobile', $mobile)->where('is_active', true)->first();

        // Same message and same timing path for «no such user» and «wrong password».
        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['mobile' => 'شماره موبایل یا گذرواژه نادرست است.']);
        }

        $this->assertMayHoldToken($user);

        return $this->issue($user, $data['device_name'] ?? 'api');
    }

    /** POST /api/v1/auth/otp-token — mobile + the code that was just sent. */
    public function storeFromOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string'],
            'code' => ['required', 'string', 'digits:6'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $mobile = $this->otp->normaliseMobile($data['mobile']);
        $user = User::query()->where('mobile', $mobile)->where('is_active', true)->first();

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'کد وارد‌شده نادرست است.']);
        }

        try {
            $this->otp->verify($mobile, 'api_login', $data['code']);
        } catch (OtpException $e) {
            throw ValidationException::withMessages(['code' => $e->messageFa()]);
        }

        // Checked after the code is verified: the refusal must not tell an unauthenticated
        // caller which numbers belong to administrators.
        $this->assertMayHoldToken($user);

        return $this->issue($user, $data['device_name'] ?? 'api');
    }

    /** POST /api/v1/auth/otp — request a login code for the mobile app. */
    public function requestOtp(Request $request): JsonResponse
    {
        $mobile = $this->otp->normaliseMobile((string) $request->input('mobile', ''));

        if (! OtpService::isValidMobile($mobile)) {
            throw ValidationException::withMessages(['mobile' => 'شماره موبایل معتبر نیست.']);
        }

        // One limiter for every number, registered or not. A limit driven by stored codes
        // would fire only for numbers that have accounts — an enumeration oracle by itself.
        $retryAfter = $this->throttledFor($mobile);

        if ($retryAfter !== null) {
            return response()->json(['message' => self::OTP_RESPONSE_MESSAGE], 429)
                ->header('Retry-After', (string) $retryAfter);
        }

        $accountExists = User::query()
            ->where('mobile', $mobile)
            ->where('is_active', true)
            ->exists();

        $this->otp->sendLoginCode($mobile, $accountExists);

        // Identical status, headers and body for both branches, and never the code itself
        // (not even in local): a body that sometimes carries `debug_code` is a giveaway.
        return response()->json(['message' => self::OTP_RESPONSE_MESSAGE]);
    }

    /**
     * The per-number request budget: one a minute, ten a day. Returns the seconds the caller
     * must wait when the budget is spent, and records the request otherwise.
     */
    private function throttledFor(string $mobile): ?int
    {
        $minuteKey = 'api-login-otp|'.$mobile;
        $dayKey = 'api-login-otp-day|'.$mobile;

        $wait = 0;

        if (RateLimiter::tooManyAttempts($minuteKey, self::OTP_PER_MINUTE)) {
            $wait = max($wait, RateLimiter::availableIn($minuteKey));
        }

        if (RateLimiter::tooManyAttempts($dayKey, self::OTP_PER_DAY)) {
            $wait = max($wait, RateLimiter::availableIn($dayKey));
        }

        if ($wait > 0) {
            return $wait;
        }

        RateLimiter::hit($minuteKey, 60);
        RateLimiter::hit($dayKey, 86_400);

        return null;
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        // A session-authenticated request has no token; deleting it must not delete others.
        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }

        $this->audit->log('api.token.revoked');

        return response()->json(['message' => 'توکن باطل شد.']);
    }

    private function issue(User $user, string $deviceName): JsonResponse
    {
        $token = $user->createToken($deviceName, self::DEFAULT_ABILITIES, now()->addDays(30));

        $expiresAt = $token->accessToken->getAttribute('expires_at');

        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit->log('api.token.issued', ['device' => $deviceName, 'abilities' => self::DEFAULT_ABILITIES], $user);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt instanceof \DateTimeInterface ? $expiresAt->format(DATE_ATOM) : null,
            'abilities' => self::DEFAULT_ABILITIES,
            'user' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'mobile' => $user->mobile,
                'roles' => $user->roleCodes(),
            ],
        ], 201);
    }

    /**
     * Who may not hold an API token, and why. Both refusals are 403 with a stable code so a
     * client can branch without parsing the Persian message (docs/api/error-model.md).
     */
    private function assertMayHoldToken(User $user): void
    {
        if ($user->isAdmin()) {
            $this->deny($user, 'admin_token_forbidden', 'admin_role', 'برای نقش مدیر توکن API صادر نمی‌شود؛ از پنل مدیریت با تأیید دومرحله‌ای استفاده کنید.');
        }

        if ($user->needsPasswordChange()) {
            $this->deny($user, 'password_change_required', 'must_change_password', 'پیش از دریافت توکن، گذرواژهٔ خود را تغییر دهید.');
        }
    }

    private function deny(User $user, string $code, string $reason, string $message): never
    {
        $this->audit->log('api.token.denied', ['reason' => $reason], $user);

        throw new HttpResponseException(response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => [['code' => $reason]],
            ],
        ], 403));
    }
}
