<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Http\Controllers\Api;

use App\Models\User;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Loyalty\Domain\Models\PointEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/points — the buyer's own balance and ledger entries, scoped by user id.
 */
final class PointsController
{
    public function __construct(private readonly PointsLedger $ledger) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $entries = PointEntry::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => [
                'balance' => $this->ledger->balanceFor($user),
                'entries' => $entries->map(static fn (PointEntry $entry): array => [
                    'id' => (int) $entry->getKey(),
                    'points' => (int) $entry->points,
                    'entry_type' => $entry->entry_type,
                    'reason_code' => $entry->reason_code,
                    'reference' => $entry->reference,
                    'created_at' => $entry->created_at->toIso8601String(),
                ])->all(),
            ],
        ]);
    }
}
