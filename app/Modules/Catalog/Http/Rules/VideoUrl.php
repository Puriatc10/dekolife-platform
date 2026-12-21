<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A product video is a link (no video upload in the MVP): an absolute https URL on Aparat or
 * YouTube. Anything else — http, other hosts, relative paths — is refused.
 */
final class VideoUrl implements ValidationRule
{
    /** @var array<int, string> */
    private const HOSTS = [
        'aparat.com',
        'www.aparat.com',
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'youtu.be',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail('نشانی ویدئو الزامی است.');

            return;
        }

        $parts = parse_url(trim($value));

        if ($parts === false
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || ! isset($parts['host'])
            || ! in_array(strtolower($parts['host']), self::HOSTS, true)) {
            $fail('نشانی ویدئو باید یک آدرس https از آپارات یا یوتیوب باشد.');
        }
    }
}
