<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain;

/**
 * A server-to-server verification result (ADR-0014 §3).
 *
 * `captured` means the provider confirmed a final successful debit of `verifiedAmount` Toman
 * with a non-empty reference. `pending` (timeout, 5xx, authorisation-only) and `failed`
 * (declined, malformed, untrusted) never capture anything.
 */
final readonly class GatewayResult
{
    public const STATUS_CAPTURED = 'captured';

    public const STATUS_PENDING = 'pending';

    public const STATUS_FAILED = 'failed';

    private function __construct(
        public string $status,
        public int $verifiedAmount,
        public string $gatewayReference,
        public string $currency,
        public ?string $message,
    ) {}

    public static function captured(int $amount, string $gatewayReference, string $currency = 'IRT'): self
    {
        return new self(self::STATUS_CAPTURED, $amount, $gatewayReference, $currency, null);
    }

    public static function pending(string $message = 'gateway_pending'): self
    {
        return new self(self::STATUS_PENDING, 0, '', 'IRT', $message);
    }

    public static function failed(string $message = 'gateway_failed'): self
    {
        return new self(self::STATUS_FAILED, 0, '', 'IRT', $message);
    }

    public function isCaptured(): bool
    {
        return $this->status === self::STATUS_CAPTURED;
    }
}
