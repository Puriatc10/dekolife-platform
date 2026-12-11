<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An all-or-nothing refusal of the stock leg of a checkout (ADR-0013 §4, DEC-102).
 *
 * The context names every short line — product, variant, requested quantity and currently
 * available quantity — so the buyer can correct the cart. No order, no hold and no counter
 * change exists after this is thrown: the transaction has already rolled back.
 */
final class InsufficientStockException extends CommerceException
{
    /**
     * @param  array<int, array<string, int|null>>  $lines
     */
    public function __construct(array $lines)
    {
        parent::__construct(
            'موجودی برخی از اقلام سبد کافی نیست؛ هیچ سفارشی ثبت نشد.',
            'stock_changed',
            Response::HTTP_CONFLICT,
            ['lines' => $lines],
        );
    }
}
