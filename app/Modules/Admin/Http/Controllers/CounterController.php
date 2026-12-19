<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\View\View;

/** Admin simple counters page. */
final class CounterController
{
    public function index(): View
    {
        return view('admin::counters.index', [
            'counters' => [
                'users' => User::query()->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'orders' => Order::query()->count(),
                'sub_orders' => SubOrder::query()->count(),
                'paid_sub_orders' => SubOrder::query()->where('status', SubOrder::STATUS_PAID)->count(),
                'shipped_sub_orders' => SubOrder::query()->where('status', SubOrder::STATUS_SHIPPED)->count(),
                'payments' => Payment::query()->count(),
                'captured_payments' => Payment::query()->where('status', Payment::STATUS_CAPTURED)->count(),
                'refunds' => PaymentRefund::query()->count(),
                'commissions' => Commission::query()->count(),
            ],
        ]);
    }
}
