<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The same idempotency key replayed with a different payload, or a checkout against a cart
 * that is no longer active (ADR-0013 §2 step 1).
 *
 * A replay with the *same* payload is not an error: it returns the order that was already
 * created, which is what makes a double-tapped "place order" button safe.
 */
final class CheckoutConflictException extends CommerceException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, string $errorCode, array $context = [])
    {
        parent::__construct($message, $errorCode, Response::HTTP_CONFLICT, $context);
    }
}
