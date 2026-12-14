<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain\Contract;

use App\Modules\Payments\Domain\GatewayInitiation;
use App\Modules\Payments\Domain\GatewayIntent;
use App\Modules\Payments\Domain\GatewayResult;

/**
 * One bank behind the same contract (ADR-0008 §1).
 *
 * The driver is the only place that knows a provider's HTTP shape. It sends the internal
 * reference and the server-computed amount, and `verify()` returns the *server-side* fact —
 * never the browser's claim. Amounts crossing this boundary are integer Toman after the
 * driver's explicit Rial→Toman conversion.
 */
interface GatewayDriver
{
    public function key(): string;

    public function initiate(GatewayIntent $intent): GatewayInitiation;

    public function verify(GatewayIntent $intent): GatewayResult;

    public function refund(GatewayIntent $intent, int $amount, string $refundReference): bool;
}
