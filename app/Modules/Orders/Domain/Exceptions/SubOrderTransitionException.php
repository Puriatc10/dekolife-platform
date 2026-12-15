<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;

/** A forbidden or unresolvable sub-order transition is a 409 refusal, never a silent write. */
final class SubOrderTransitionException extends CommerceException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, string $errorCode, array $context = [])
    {
        parent::__construct($message, $errorCode, 409, $context);
    }
}
