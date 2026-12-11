<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The quote the buyer acknowledged is no longer the quote the server can honour (DEC-102,
 * ADR-0013 §4).
 *
 * No order and no hold are created. The context carries both totals so the buyer sees the old
 * and the new price and has to acknowledge the new hash explicitly; a price increase is never
 * silently accepted.
 */
final class QuoteChangedException extends CommerceException
{
    /**
     * @param  array<string, mixed>  $acknowledged
     * @param  array<string, mixed>  $current
     */
    public function __construct(array $acknowledged, array $current)
    {
        parent::__construct(
            'قیمت یا شرایط سبد تغییر کرده است؛ برای ادامه باید قیمت جدید را تأیید کنید.',
            'checkout_changed',
            Response::HTTP_CONFLICT,
            [
                'acknowledged_quote_hash' => $acknowledged['quote_hash'] ?? null,
                'acknowledged_total_amount' => $acknowledged['total_amount'] ?? null,
                'current_quote_hash' => $current['quote_hash'] ?? null,
                'current_total_amount' => $current['total_amount'] ?? null,
                'current_subtotal_amount' => $current['subtotal_amount'] ?? null,
                'current_discount_amount' => $current['discount_amount'] ?? null,
            ],
        );
    }
}
