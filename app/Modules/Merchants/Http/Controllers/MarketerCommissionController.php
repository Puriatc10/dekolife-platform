<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Http\Controllers;

use App\Models\User;
use App\Modules\Merchants\Domain\Models\Commission;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The marketer's own commission records (پیوست ۶ بند ۳، پیوست ۳ S3). Every query is scoped
 * by `marketer_user_id`, so another marketer's record is a 404, never a 403.
 */
final class MarketerCommissionController
{
    public function index(Request $request): View
    {
        /** @var User $marketer */
        $marketer = $request->user();

        $commissions = Commission::query()
            ->where('marketer_user_id', $marketer->getKey())
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $pendingTotal = (int) $commissions->sum('amount');

        return view('merchants::marketer.commissions', [
            'marketer' => $marketer,
            'commissions' => $commissions,
            'pendingTotal' => $pendingTotal,
        ]);
    }

    public function show(Request $request, int $commission): View
    {
        /** @var User $marketer */
        $marketer = $request->user();

        $record = Commission::query()
            ->where('marketer_user_id', $marketer->getKey())
            ->whereKey($commission)
            ->firstOrFail();

        return view('merchants::marketer.commission', [
            'marketer' => $marketer,
            'commission' => $record,
        ]);
    }
}
