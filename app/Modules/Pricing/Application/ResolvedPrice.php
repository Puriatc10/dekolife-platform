<?php

declare(strict_types=1);

namespace App\Modules\Pricing\Application;

use App\Modules\Identity\Domain\RoleCode;
use App\Shared\Money;

/**
 * The one price a viewer may see for a product, already resolved and already formatted.
 *
 * This object is the API/HTML contract for a price (ADR-0011): it carries no map, no other
 * level's amount, and no way to ask for one. If a response holds a `ResolvedPrice`, it holds
 * exactly the level that was allowed to see it.
 */
final readonly class ResolvedPrice
{
    public function __construct(
        public Money $amount,
        public int $discountPercent,
        public Money $finalAmount,
        public RoleCode $level,
        public bool $fallback,
    ) {}

    /** @return array{amount: int, discount_percent: int, final_amount: int, currency: string, level: string, fallback: bool} */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount->toToman(),
            'discount_percent' => $this->discountPercent,
            'final_amount' => $this->finalAmount->toToman(),
            'currency' => 'IRT',
            'level' => $this->level->value,
            'fallback' => $this->fallback,
        ];
    }

    public function isDiscounted(): bool
    {
        return $this->discountPercent > 0;
    }
}
