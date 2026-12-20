<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class DashboardController
{
    public function index(Request $request): View
    {
        $events = DB::table('adm_audit_logs')
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'event', 'actor_id', 'actor_role', 'created_at']);

        return view('admin::dashboard', [
            'user' => $request->user(),
            'activeRole' => $request->user()?->activeRole(),
            'events' => $events,
            'counters' => [
                'users' => User::query()->count(),
                'pending_merchants' => MerchantProfile::query()->where('status', MerchantProfile::STATUS_PENDING)->count(),
                'orders' => Order::query()->count(),
                'paid_sub_orders' => SubOrder::query()->where('status', SubOrder::STATUS_PAID)->count(),
                'captured_payments' => Payment::query()->where('status', Payment::STATUS_CAPTURED)->count(),
                'refunds' => PaymentRefund::query()->count(),
            ],
        ]);
    }
}
