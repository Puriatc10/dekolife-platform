<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain;

/** What the gateway returned when the intent was opened: its session token and redirect page. */
final readonly class GatewayInitiation
{
    public function __construct(
        public ?string $authority,
        public ?string $redirectUrl,
    ) {}
}
