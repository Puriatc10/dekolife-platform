<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin sub-orders list/detail plus the paid-cancellation exception path. */
final class SubOrderController
{
    public function __construct(
        private readonly FulfilmentService $fulfilment,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $allowed = [
            SubOrder::STATUS_PAID,
            SubOrder::STATUS_CONFIRMED,
            SubOrder::STATUS_SHIPPED,
            SubOrder::STATUS_DELIVERED,
            SubOrder::STATUS_CANCELLED,
        ];

        $subOrders = SubOrder::query()
            ->when(in_array($status, $allowed, true), static fn ($query) => $query->where('status', $status))
            ->with(['order', 'seller'])
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin::sub-orders.index', [
            'status' => $status,
            'subOrders' => $subOrders,
        ]);
    }

    public function show(int $subOrder): View
    {
        $model = SubOrder::query()
            ->with(['items', 'order.buyer', 'seller'])
            ->findOrFail($subOrder);

        return view('admin::sub-orders.show', [
            'subOrder' => $model,
        ]);
    }

    public function cancel(Request $request, int $subOrder): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:400'],
        ]);

        $model = SubOrder::query()->findOrFail($subOrder);

        /** @var User $admin */
        $admin = $request->user();

        try {
            $this->fulfilment->cancel($admin, $model);
        } catch (SubOrderTransitionException $e) {
            return back()->withErrors(['sub_order' => $e->getMessage()]);
        }

        $this->audit->log('admin.sub_order.cancel_reason', [
            'sub_order_id' => (int) $model->getKey(),
            'reason' => (string) $data['reason'],
        ], $model);

        return back()->with('status', 'زیرسفارش لغو و درخواست بازگشت وجه ثبت شد.');
    }
}
