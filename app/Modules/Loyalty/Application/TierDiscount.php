<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Application;

/**
 * The tiered next-invoice discount (page 7 / پیوست ۴ بند ۲۰), resolved from the points balance
 * and nothing else. Bands are configuration, so a change to a threshold is a config edit that
 * applies to new quotes only — historical order lines keep their snapshot.
 */
final class TierDiscount
{
    /**
     * @return array{min_points: int, max_points: int|null, basis_points: int}|null
     */
    public function bandFor(int $points): ?array
    {
        $bands = config('loyalty.tier_discount.bands', []);

        if (! is_array($bands)) {
            return null;
        }

        foreach ($bands as $band) {
            if (! is_array($band)) {
                continue;
            }

            $min = (int) ($band['min_points'] ?? 0);
            $max = isset($band['max_points']) ? (int) $band['max_points'] : null;
            $basisPoints = (int) ($band['basis_points'] ?? 0);

            if ($points >= $min && ($max === null || $points <= $max)) {
                return ['min_points' => $min, 'max_points' => $max, 'basis_points' => $basisPoints];
            }
        }

        return null;
    }
}
