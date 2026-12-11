<?php

declare(strict_types=1);

namespace App\Modules\Cart\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A cart line that cannot be bought: the product is archived, the variant disabled, the seller
 * inactive or there is no price for the buyer's level.
 *
 * Checkout treats such a line exactly like a stock shortage — the whole cart is refused
 * (ADR-0013 §4), so this is the cart-level answer that tells the buyer which line to remove.
 */
final class UnavailableLineException extends CommerceException
{
    /**
     * @param  array<int, array<string, int|null|string>>  $lines
     */
    public function __construct(array $lines)
    {
        parent::__construct(
            'یکی از اقلام سبد دیگر قابل خرید نیست؛ هیچ سفارشی ثبت نشد.',
            'line_unavailable',
            Response::HTTP_CONFLICT,
            ['lines' => $lines],
        );
    }
}
