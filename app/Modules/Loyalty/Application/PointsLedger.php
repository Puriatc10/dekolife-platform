<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Application;

use App\Models\User;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use InvalidArgumentException;

/**
 * The only writer of `loy_point_entries`.
 *
 * `award()` is replay-safe: the unique `reference` is the idempotency key, so the same economic
 * event can never post twice. `balanceFor()` derives the balance from the ledger rather than
 * trusting a counter column.
 */
final class PointsLedger
{
    public function award(
        User $user,
        int $points,
        string $reasonCode,
        string $reference,
        ?string $sourceType = null,
        ?int $sourceId = null,
    ): PointEntry {
        if ($points <= 0) {
            throw new InvalidArgumentException('امتیاز باید عددی مثبت باشد.');
        }

        $existing = PointEntry::query()->where('reference', $reference)->first();

        if ($existing !== null) {
            return $existing;
        }

        return PointEntry::query()->create([
            'user_id' => $user->getKey(),
            'points' => $points,
            'entry_type' => PointEntry::TYPE_AWARD,
            'reason_code' => $reasonCode,
            'reference' => $reference,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'created_at' => now(),
        ]);
    }

    public function balanceFor(User $user): int
    {
        return (int) PointEntry::query()->where('user_id', $user->getKey())->sum('points');
    }
}
