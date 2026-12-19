<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Reads the newest SMS message from the log driver so a local demo can show the registration
 * OTP without grepping the log. The registration screen also shows the code in its debug box
 * when APP_ENV=local and APP_DEBUG=true.
 */
final class DemoOtpCommand extends Command
{
    protected $signature = 'demo:otp';

    protected $description = 'Print the latest SMS OTP written by the log driver (local/testing only).';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('این دستور فقط در محیط محلی/آزمایشی در دسترس است.');

            return self::FAILURE;
        }

        $path = storage_path('logs/laravel.log');

        if (! is_file($path)) {
            $this->error('فایلی برای لاگ پیامک پیدا نشد.');

            return self::FAILURE;
        }

        $size = (int) filesize($path);
        $handle = fopen($path, 'rb');
        $chunk = '';

        if ($handle !== false) {
            fseek($handle, max(0, $size - 65_536));
            $chunk = (string) stream_get_contents($handle);
            fclose($handle);
        }

        if (preg_match_all('/\[sms:log\] outgoing message (\{[^\n]*\})/u', $chunk, $matches) === false
            || $matches[1] === []) {
            $this->error('پیامک ثبت‌شده‌ای در لاگ نیست؛ ابتدا فرم ثبت‌نام را ارسال کنید.');

            return self::FAILURE;
        }

        $last = (string) end($matches[1]);
        $payload = json_decode($last, true);

        if (! is_array($payload)) {
            $this->error('آخرین پیامک لاگ خوانده نشد.');

            return self::FAILURE;
        }

        $message = (string) ($payload['message'] ?? '');
        $this->line('موبایل: '.((string) ($payload['mobile'] ?? '')));
        $this->line('پیام: '.$message);

        if (preg_match('/\b(\d{6})\b/', $message, $code) === 1) {
            $this->line('کد تأیید: '.$code[1]);
        }

        return self::SUCCESS;
    }
}
