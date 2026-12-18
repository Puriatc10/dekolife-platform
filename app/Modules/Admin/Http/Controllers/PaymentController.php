<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Payments\Domain\Models\Payment;
use Illuminate\View\View;

/** Admin read-only payments list. */
final class PaymentController
{
    public function index(): View
    {
        $payments = Payment::query()
            ->with('order')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin::payments.index', [
            'payments' => $payments,
        ]);
    }
}
