<?php

declare(strict_types=1);

namespace App\Shared\Commerce;

use RuntimeException;

/**
 * Base class for the refusals the commerce modules raise (cart, checkout, reservation).
 *
 * A refusal is a *decision*, not an accident: it carries a stable machine-readable code, the
 * HTTP status the edge should answer with and the evidence the caller needs to correct itself
 * (old/new quote, the short lines, the offending holds). Rendering lives once in
 * `bootstrap/app.php`, so a controller never has to translate an exception into JSON.
 */
abstract class CommerceException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly int $httpStatus,
        private readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return $this->context;
    }
}
