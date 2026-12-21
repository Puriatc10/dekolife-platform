<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers\Supplier;

use App\Models\User;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Supplier panel: own sub-orders, confirm and ship with a waybill. */
final class SubOrderController
{
    public function __construct(private readonly FulfilmentService $fulfilment) {}

    public function index(Request $request): View
    {
        $supplier = $this->supplier($request);
        $status = (string) $request->query('status', '');
        $allowed = [
            SubOrder::STATUS_PAID,
            SubOrder::STATUS_CONFIRMED,
            SubOrder::STATUS_SHIPPED,
            SubOrder::STATUS_DELIVERED,
            SubOrder::STATUS_CANCELLED,
        ];

        $subOrders = SubOrder::query()
            ->where('seller_user_id', $supplier->getKey())
            ->when(in_array($status, $allowed, true), static fn ($query) => $query->where('status', $status))
            ->with('order')
            ->orderByDesc('id')
            ->paginate(20);

        return view('orders::supplier.sub-orders.index', [
            'panel' => 'supplier',
            'status' => $status,
            'subOrders' => $subOrders,
        ]);
    }

    public function show(Request $request, int $subOrder): View
    {
        $supplier = $this->supplier($request);

        $model = SubOrder::query()
            ->whereKey($subOrder)
            ->where('seller_user_id', $supplier->getKey())
            ->with(['items.product.media', 'order.buyer'])
            ->firstOrFail();

        return view('orders::supplier.sub-orders.show', [
            'panel' => 'supplier',
            'subOrder' => $model,
        ]);
    }

    public function confirm(Request $request, int $subOrder): RedirectResponse
    {
        $supplier = $this->supplier($request);
        $model = $this->scoped($supplier, $subOrder);

        try {
            $this->fulfilment->confirm($supplier, $model);
        } catch (SubOrderTransitionException $e) {
            return back()->withErrors(['sub_order' => $e->getMessage()]);
        }

        return back()->with('status', 'زیرسفارش تأیید شد.');
    }

    public function ship(Request $request, int $subOrder): RedirectResponse
    {
        $supplier = $this->supplier($request);
        $model = $this->scoped($supplier, $subOrder);

        $data = $request->validate([
            'waybill_number' => ['required', 'string', 'max:64'],
        ]);

        try {
            $this->fulfilment->ship($supplier, $model, (string) $data['waybill_number']);
        } catch (SubOrderTransitionException $e) {
            return back()->withErrors(['waybill_number' => $e->getMessage()]);
        }

        return back()->with('status', 'شمارهٔ بارنامه ثبت و زیرسفارش ارسال شد.');
    }

    private function scoped(User $supplier, int $subOrder): SubOrder
    {
        return SubOrder::query()
            ->whereKey($subOrder)
            ->where('seller_user_id', $supplier->getKey())
            ->firstOrFail();
    }

    private function supplier(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
