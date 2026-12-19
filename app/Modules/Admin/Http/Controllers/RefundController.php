<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\View\View;

/** Admin read-only refunds list. */
final class RefundController
{
    public function index(): View
    {
        $refunds = PaymentRefund::query()
            ->with('payment')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin::refunds.index', [
            'refunds' => $refunds,
        ]);
    }
}
