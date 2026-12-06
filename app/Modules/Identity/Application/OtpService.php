<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Domain\Exceptions\OtpException;
use App\Modules\Notifications\Contracts\SmsDriver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * One-time codes for registration, password reset and mobile change (REQ-IAM-001/003).
 *
 * Until the client's SMS provider is chosen (AMB-NTF-001) the driver is `log` or `fake`, so
 * the code is only visible in the log or to a test — never in the HTTP response, except in
 * `local` when `app.debug` is on, which is the documented way to demo the flow without a
 * provider. That exception is gated by environment, not by a toggle a caller can flip.
 */
final class OtpService
{
    public function __construct(private readonly SmsDriver $sms) {}

    /**
     * Issue a code and deliver it. Returns the plain code only when the caller is allowed
     * to see it (local debugging), otherwise null.
     *
     * @param  array<string, mixed>  $payload
     */
    public function issue(string $mobile, string $purpose, array $payload = []): ?string
    {
        $mobile = $this->normaliseMobile($mobile);
        $this->assertNotThrottled($mobile, $purpose);

        return $this->emit($mobile, $purpose, $payload, deliver: true);
    }

    /**
     * The mobile login code.
     *
     * The API endpoint owns the rate limit for this purpose: it applies one to every number,
     * registered or not, because a limit that only fires for registered numbers is itself an
     * enumeration oracle. For the same reason the code is generated and hashed even when no
     * account exists — `$accountExists` decides only whether the row is stored and the SMS
     * sent, not how much work the request does.
     */
    public function sendLoginCode(string $mobile, bool $accountExists): ?string
    {
        return $this->emit($this->normaliseMobile($mobile), 'api_login', [], deliver: $accountExists);
    }

    /**
     * Generate a code and, when asked, store and deliver it. The hashing happens either way:
     * it is the expensive part of issuing, and skipping it for unknown numbers would make the
     * endpoint answer measurably faster for them.
     *
     * @param  array<string, mixed>  $payload
     */
    private function emit(string $mobile, string $purpose, array $payload, bool $deliver): ?string
    {
        $length = (int) config('sms.otp.length', 6);
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
        $hash = Hash::make($code);

        if (! $deliver) {
            return null;
        }

        DB::table('iam_otp_codes')->insert([
            'mobile' => $mobile,
            'purpose' => $purpose,
            'code_hash' => $hash,
            'payload' => $payload === [] ? null : json_encode($payload, JSON_UNESCAPED_UNICODE),
            'attempts' => 0,
            'expires_at' => now()->addSeconds((int) config('sms.otp.ttl_seconds', 300)),
            'requested_ip' => request()->ip(),
            'created_at' => now(),
        ]);

        $this->sms->send($mobile, "کد تأیید {$this->brand()} {$code}");

        return $this->exposesCode() ? $code : null;
    }

    /**
     * Verify a code and return the payload it was issued with. On success the code is
     * consumed; a wrong code burns an attempt (three, then the code is dead).
     *
     * The row is read with `lockForUpdate()` inside a transaction, so two simultaneous
     * submissions of the same code cannot both see "attempts left" or both consume it. The
     * failure is *returned* from the transaction rather than thrown inside it: an exception
     * would roll back the attempt we just recorded and hand the caller a fresh code.
     *
     * @return array<string, mixed>
     */
    public function verify(string $mobile, string $purpose, string $code): array
    {
        $mobile = $this->normaliseMobile($mobile);

        /** @var array{payload?: array<string, mixed>, error?: OtpException} $result */
        $result = DB::transaction(function () use ($mobile, $purpose, $code): array {
            $row = DB::table('iam_otp_codes')
                ->where('mobile', $mobile)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return ['error' => OtpException::notIssued()];
            }

            if (now()->greaterThan($row->expires_at)) {
                return ['error' => OtpException::expired()];
            }

            if ((int) $row->attempts >= (int) config('sms.otp.max_attempts', 3)) {
                return ['error' => OtpException::tooManyAttempts()];
            }

            if (! Hash::check($code, $row->code_hash)) {
                DB::table('iam_otp_codes')->where('id', $row->id)->increment('attempts');

                return ['error' => OtpException::invalid()];
            }

            // Conditional consume: if another request consumed the row while we waited for the
            // lock, this updates nothing and the code is treated as no longer valid.
            $consumed = DB::table('iam_otp_codes')
                ->where('id', $row->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            if ($consumed === 0) {
                return ['error' => OtpException::invalid()];
            }

            $payload = $row->payload === null ? [] : json_decode((string) $row->payload, true);

            return ['payload' => is_array($payload) ? $payload : []];
        });

        if (isset($result['error'])) {
            throw $result['error'];
        }

        return $result['payload'] ?? [];
    }

    /** Persian/Arabic digits and separators are what a user types; normalise before use. */
    public function normaliseMobile(string $mobile): string
    {
        $mobile = Str::of($mobile)
            ->replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'])
            ->replace(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'])
            ->replaceMatches('/[^0-9]/', '')
            ->toString();

        if (str_starts_with($mobile, '98')) {
            $mobile = '0'.substr($mobile, 2);
        }

        if (str_starts_with($mobile, '9') && strlen($mobile) === 10) {
            $mobile = '0'.$mobile;
        }

        return $mobile;
    }

    public static function isValidMobile(string $mobile): bool
    {
        return (bool) preg_match('/^09\d{9}$/', $mobile);
    }

    private function assertNotThrottled(string $mobile, string $purpose): void
    {
        $recent = DB::table('iam_otp_codes')
            ->where('mobile', $mobile)
            ->where('purpose', $purpose)
            ->where('created_at', '>=', now()->subSeconds(60))
            ->exists();

        if ($recent) {
            throw OtpException::tooSoon();
        }

        $daily = DB::table('iam_otp_codes')
            ->where('mobile', $mobile)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($daily >= 10) {
            throw OtpException::tooManyRequests();
        }
    }

    /** Only a local, debugging session may see the code in the response. */
    private function exposesCode(): bool
    {
        return app()->environment('local') && (bool) config('app.debug');
    }

    private function brand(): string
    {
        return (string) config('app.brand.fa', 'دکولایف');
    }
}
