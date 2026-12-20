<?php

declare(strict_types=1);

namespace App\Shared;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Morilog\Jalali\Jalalian;

/**
 * Pure presentation helpers for Persian digits, integer Toman display, Jalali dates,
 * and fixed Persian status/role vocabularies (docs/UX/design-system.md §7–§8).
 *
 * Formatting only: never computes money, taxes, discounts, or state transitions.
 */
final class PersianFormat
{
    /** @var array<int|string, string> */
    private const DIGIT_MAP = [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
    ];

    /** @var array<string, array{label: string, tone: string, icon: string}> */
    private const STATUSES = [
        // Orders & sub-orders
        'awaiting_payment' => ['label' => 'در انتظار پرداخت', 'tone' => 'warning', 'icon' => 'clock'],
        'awaiting_confirmation' => ['label' => 'در انتظار تأیید', 'tone' => 'warning', 'icon' => 'clock'],
        'paid' => ['label' => 'پرداخت‌شده', 'tone' => 'info', 'icon' => 'check-circle'],
        'confirmed' => ['label' => 'تأییدشده', 'tone' => 'brand', 'icon' => 'check-circle'],
        'processing' => ['label' => 'در حال آماده‌سازی', 'tone' => 'info', 'icon' => 'package'],
        'preparing' => ['label' => 'در حال آماده‌سازی', 'tone' => 'info', 'icon' => 'package'],
        'ready_to_ship' => ['label' => 'آمادهٔ ارسال', 'tone' => 'brand', 'icon' => 'package'],
        'partially_shipped' => ['label' => 'تا حدی ارسال‌شده', 'tone' => 'info', 'icon' => 'truck'],
        'shipped' => ['label' => 'ارسال‌شده', 'tone' => 'info', 'icon' => 'truck'],
        'partially_delivered' => ['label' => 'تا حدی تحویل‌شده', 'tone' => 'success', 'icon' => 'check-circle'],
        'delivered' => ['label' => 'تحویل‌شده', 'tone' => 'success', 'icon' => 'check-circle'],
        'completed' => ['label' => 'تکمیل‌شده', 'tone' => 'success', 'icon' => 'check-circle'],
        'partially_cancelled' => ['label' => 'تا حدی لغوشده', 'tone' => 'danger', 'icon' => 'x-circle'],
        'cancelled' => ['label' => 'لغوشده', 'tone' => 'danger', 'icon' => 'x-circle'],
        'expired' => ['label' => 'منقضی‌شده', 'tone' => 'neutral', 'icon' => 'clock'],
        'returned' => ['label' => 'مرجوع‌شده', 'tone' => 'danger', 'icon' => 'rotate-ccw'],
        'refunded' => ['label' => 'بازپرداخت‌شده', 'tone' => 'neutral', 'icon' => 'rotate-ccw'],
        // Payments & refunds
        'initiated' => ['label' => 'ایجادشده', 'tone' => 'neutral', 'icon' => 'clock'],
        'captured' => ['label' => 'موفق', 'tone' => 'success', 'icon' => 'check-circle'],
        'applied' => ['label' => 'اعمال‌شده', 'tone' => 'success', 'icon' => 'check-circle'],
        'failed' => ['label' => 'ناموفق', 'tone' => 'danger', 'icon' => 'x-circle'],
        'unpaid' => ['label' => 'پرداخت‌نشده', 'tone' => 'warning', 'icon' => 'clock'],
        'requested' => ['label' => 'درخواست‌شده', 'tone' => 'warning', 'icon' => 'clock'],
        'processed' => ['label' => 'پردازش‌شده', 'tone' => 'success', 'icon' => 'check-circle'],
        'partially_refunded' => ['label' => 'تا حدی بازپرداخت‌شده', 'tone' => 'warning', 'icon' => 'rotate-ccw'],
        // Merchants / commissions / approvals
        'pending' => ['label' => 'در انتظار تأیید', 'tone' => 'warning', 'icon' => 'clock'],
        'approved' => ['label' => 'تأییدشده', 'tone' => 'success', 'icon' => 'check-circle'],
        'rejected' => ['label' => 'ردشده', 'tone' => 'danger', 'icon' => 'x-circle'],
        'reversed' => ['label' => 'برگشت‌خورده', 'tone' => 'danger', 'icon' => 'rotate-ccw'],
        'award' => ['label' => 'کمیسیون', 'tone' => 'success', 'icon' => 'check-circle'],
        'reversal' => ['label' => 'برگشت کمیسیون', 'tone' => 'danger', 'icon' => 'rotate-ccw'],
        // Catalog products & accounts
        'published' => ['label' => 'منتشرشده', 'tone' => 'success', 'icon' => 'check-circle'],
        'draft' => ['label' => 'پیش‌نویس', 'tone' => 'neutral', 'icon' => 'file-text'],
        'archived' => ['label' => 'بایگانی‌شده', 'tone' => 'danger', 'icon' => 'archive'],
        'active' => ['label' => 'فعال', 'tone' => 'success', 'icon' => 'check-circle'],
        'inactive' => ['label' => 'غیرفعال', 'tone' => 'neutral', 'icon' => 'minus-circle'],
        'in_stock' => ['label' => 'موجود', 'tone' => 'success', 'icon' => 'check-circle'],
        'out_of_stock' => ['label' => 'ناموجود', 'tone' => 'danger', 'icon' => 'x-circle'],
    ];

    public static function digits(int|float|string|null $value): string
    {
        if ($value === null) {
            return '';
        }

        return strtr((string) $value, self::DIGIT_MAP);
    }

    public static function number(int|string $value): string
    {
        $int = is_int($value) ? $value : (int) $value;
        $sign = $int < 0 ? '−' : '';
        $grouped = str_replace(',', "\u{066C}", number_format(abs($int)));

        return $sign.self::digits($grouped);
    }

    public static function money(int|string $amount, bool $withUnit = true): string
    {
        $formatted = self::number($amount);

        return $withUnit ? $formatted."\u{00A0}تومان" : $formatted;
    }

    public static function decimal(float|int|string $value, int $decimals = 1): string
    {
        $formatted = number_format((float) $value, $decimals, "\u{066B}", "\u{066C}");

        return self::digits($formatted);
    }

    public static function percent(int|float|string $value): string
    {
        return self::digits($value).'٪';
    }

    public static function date(?CarbonInterface $date, bool $withTime = false): string
    {
        if ($date === null) {
            return '—';
        }

        $tehran = Carbon::instance($date)->timezone('Asia/Tehran');
        $jalali = Jalalian::fromCarbon($tehran);
        $format = $withTime ? 'Y/m/d، H:i' : 'Y/m/d';

        return self::digits($jalali->format($format));
    }

    /**
     * @return array{label: string, tone: string, icon: string}
     */
    public static function statusMeta(string $status): array
    {
        return self::STATUSES[$status] ?? [
            'label' => $status,
            'tone' => 'neutral',
            'icon' => 'info',
        ];
    }

    public static function roleLabel(string $code): string
    {
        return match ($code) {
            'consumer' => 'مصرف‌کننده',
            'store' => 'فروشگاه (همکار)',
            'supplier' => 'تأمین‌کننده',
            'marketer' => 'بازاریاب',
            'admin' => 'مدیر سامانه',
            default => $code,
        };
    }
}
