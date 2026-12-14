<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The order cannot be paid right now: it is not awaiting payment, or its hold window closed.
 * The buyer is told to place a fresh order rather than paying into a dead intent.
 */
final class PaymentConflictException extends CommerceException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, string $errorCode, array $context = [])
    {
        parent::__construct($message, $errorCode, Response::HTTP_CONFLICT, $context);
    }
}
