<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * One normalisation for Persian search text (REQ-CAT-002).
 *
 * Persian and Arabic keyboards produce different code points for the same letter — "كتاب" and
 * "کتاب" look identical on screen and are two different strings to a database — and users mix
 * the digit sets (۱۲۳ / ١٢٣ / 123) freely. The ZWNJ that half of all compound words carry, and
 * the tatweel people use to stretch a word, are invisible but break a LIKE match. Every one of
 * those cases is a miss unless both sides are folded to the same form.
 *
 * Both the indexed text (Product::$search_text, maintained on save) and the query go through
 * this class. Normalising only one side would leave the mismatch in place, which is why the
 * call sites are a pair and the migration backfills existing rows.
 */
final class PersianText
{
    /** Arabic forms of letters that Persian writes differently. */
    private const LETTERS = [
        "\u{064A}" => "\u{06CC}", // ARABIC YEH (ي) -> PERSIAN YEH (ی)
        "\u{0649}" => "\u{06CC}", // ARABIC ALEF MAKSURA (ى) -> PERSIAN YEH
        "\u{0643}" => "\u{06A9}", // ARABIC KAF (ك) -> KEHEH (ک)
        "\u{06C0}" => "\u{0647}", // HEH WITH YEH ABOVE (ۀ) -> HEH (ه)
    ];

    /**
     * Invisible characters that never carry meaning in a search term: ZWNJ, ZWJ, tatweel,
     * the two direction marks and the byte-order mark.
     */
    private const INVISIBLE = [
        "\u{200C}", "\u{200D}", "\u{0640}", "\u{200E}", "\u{200F}", "\u{FEFF}",
    ];

    /** @var array<string, string>|null */
    private static ?array $digits = null;

    public static function normalize(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $normalized = strtr($text, self::LETTERS);
        $normalized = str_replace(self::INVISIBLE, '', $normalized);
        $normalized = strtr($normalized, self::digitMap());
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        // Latin SKUs and model numbers are matched case-insensitively; Persian has no case.
        return trim(mb_strtolower($normalized));
    }

    /**
     * Persian (۰-۹) and Arabic-Indic (٠-٩) digits to ASCII.
     *
     * @return array<string, string>
     */
    private static function digitMap(): array
    {
        if (self::$digits === null) {
            $map = [];

            for ($digit = 0; $digit <= 9; $digit++) {
                $map[mb_chr(0x06F0 + $digit)] = (string) $digit; // ۰-۹
                $map[mb_chr(0x0660 + $digit)] = (string) $digit; // ٠-٩
            }

            self::$digits = $map;
        }

        return self::$digits;
    }
}
