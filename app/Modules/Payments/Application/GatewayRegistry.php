<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Modules\Payments\Domain\Contract\GatewayDriver;
use RuntimeException;

/**
 * Resolves drivers by the key stored on the payment (ADR-0008 §2, ADR-0014 §1).
 *
 * The callback path uses the payment's stored key, never a route parameter, so disabling a
 * gateway for new checkouts still lets an in-flight payment verify and refund.
 */
final class GatewayRegistry
{
    public function active(): GatewayDriver
    {
        return $this->for((string) config('payments.gateway', 'fake'));
    }

    public function for(string $key): GatewayDriver
    {
        $class = config('payments.gateways.'.$key.'.driver');

        if (! is_string($class) || ! class_exists($class)) {
            throw new RuntimeException("درگاه پرداخت [{$key}] ثبت نشده است.");
        }

        $driver = app($class);

        if (! $driver instanceof GatewayDriver) {
            throw new RuntimeException("درایور [{$class}] قرارداد GatewayDriver را پیاده‌سازی نمی‌کند.");
        }

        return $driver;
    }
}
