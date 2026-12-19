<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Shared\Security\Totp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;

/**
 * Prints the current 6-digit admin 2FA code for a local demo account, so a presenter without
 * an authenticator app can still pass the real TOTP challenge. Refused outside local/testing;
 * the secret is the one already stored by the enrolment screen.
 */
final class DemoTotpCommand extends Command
{
    protected $signature = 'demo:totp {email=admin@dekolife.test}';

    protected $description = 'Print the current admin TOTP code for a local demo (non-production only).';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('این دستور فقط در محیط محلی/آزمایشی در دسترس است.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("کاربری با ایمیل {$email} یافت نشد.");

            return self::FAILURE;
        }

        $secret = $user->two_factor_secret === null
            ? null
            : Crypt::decryptString($user->two_factor_secret);

        if ($secret === null) {
            $this->error('هنوز کلید دومرحله‌ای ساخته نشده است؛ ابتدا /admin/2fa را یک بار باز کنید.');

            return self::FAILURE;
        }

        $this->line('کلید ثبت‌شده: '.$secret);
        $this->line('کد فعلی: '.(new Totp($secret))->code());

        return self::SUCCESS;
    }
}
