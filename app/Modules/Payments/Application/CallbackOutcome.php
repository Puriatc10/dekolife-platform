<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

/**
 * The stable answer a callback receives (ADR-0014 §4/§5).
 *
 * `applied` and `duplicate` are both acknowledged to stop provider retries; `late_capture`
 * and `mismatch` acknowledge real money that was not applied to an order. `rejected` and
 * `unknown` never change any row.
 */
final readonly class CallbackOutcome
{
    public function __construct(
        public string $result,
        public ?int $paymentId = null,
    ) {}
}
