<?php

declare(strict_types=1);

namespace App\Modules\Cart\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A quantity that is not a positive whole number (DEC-104).
 *
 * Fractional metres and square metres are refused rather than rounded: a float quantity would
 * silently break stock, line totals and refunds.
 */
final class InvalidQuantityException extends CommerceException
{
    public function __construct()
    {
        parent::__construct(
            'تعداد باید عددی صحیح و بزرگ‌تر از صفر باشد.',
            'invalid_quantity',
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
