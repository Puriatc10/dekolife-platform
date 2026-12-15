<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Application;

use App\Models\User;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * The only writer of `loy_point_entries`.
 *
 * Every posting is replay-safe: the unique `reference` is the idempotency key, so the same
 * economic event can never post twice. The insert is attempted directly and a duplicate key
 * answers with the original row — a pre-check would leave a race window two processes could
 * both pass. `balanceFor()` derives the balance from the ledger rather than a counter column.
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

        return $this->post($user, $points, PointEntry::TYPE_AWARD, $reasonCode, $reference, $sourceType, $sourceId);
    }

    /**
     * A reversal is a separate append-only posting of negative points, keyed by its own
     * reference, never an update or delete of the award row.
     */
    public function reverse(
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

        return $this->post($user, -$points, PointEntry::TYPE_REVERSE, $reasonCode, $reference, $sourceType, $sourceId);
    }

    public function balanceFor(User $user): int
    {
        return (int) PointEntry::query()->where('user_id', $user->getKey())->sum('points');
    }

    private function post(
        User $user,
        int $points,
        string $entryType,
        string $reasonCode,
        string $reference,
        ?string $sourceType,
        ?int $sourceId,
    ): PointEntry {
        try {
            return PointEntry::query()->create([
                'user_id' => $user->getKey(),
                'points' => $points,
                'entry_type' => $entryType,
                'reason_code' => $reasonCode,
                'reference' => $reference,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return PointEntry::query()->where('reference', $reference)->firstOrFail();
        }
    }
}
