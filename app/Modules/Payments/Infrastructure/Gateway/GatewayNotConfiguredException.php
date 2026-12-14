<?php

declare(strict_types=1);

namespace App\Modules\Payments\Infrastructure\Gateway;

use RuntimeException;

/** A registered driver whose sandbox credentials are absent; it must never fall back to success. */
final class GatewayNotConfiguredException extends RuntimeException
{
    public function __construct(string $key)
    {
        parent::__construct("درگاه پرداخت [{$key}] پیکربندی نشده است.");
    }
}
