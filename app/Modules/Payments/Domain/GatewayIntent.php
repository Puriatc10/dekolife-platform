<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain;

/**
 * The stored intent context a driver may see (ADR-0014 §1).
 *
 * `reference` and `amount` come from `pay_payments`, never from the callback payload; the
 * callback only locates the payment row that produced this object.
 */
final readonly class GatewayIntent
{
    public function __construct(
        public string $reference,
        public int $amount,
        public string $currency,
        public ?string $authority = null,
    ) {}
}
