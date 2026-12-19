<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers\Buyer;

use App\Models\User;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Buyer panel: own orders, per-supplier status and mark-delivered. */
final class OrderController
{
    public function __construct(private readonly FulfilmentService $fulfilment) {}

    public function index(Request $request): View
    {
        $buyer = $this->buyer($request);

        $orders = Order::query()
            ->where('buyer_user_id', $buyer->getKey())
            ->orderByDesc('id')
            ->paginate(20);

        return view('orders::buyer.orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(Request $request, int $order): View
    {
        $buyer = $this->buyer($request);

        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $buyer->getKey())
            ->with(['subOrders.items'])
            ->firstOrFail();

        return view('orders::buyer.orders.show', [
            'order' => $model,
        ]);
    }

    public function deliver(Request $request, int $order, int $subOrder): RedirectResponse
    {
        $buyer = $this->buyer($request);

        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $buyer->getKey())
            ->firstOrFail();

        $child = SubOrder::query()
            ->whereKey($subOrder)
            ->where('order_id', $model->getKey())
            ->firstOrFail();

        try {
            $this->fulfilment->deliver($buyer, $child);
        } catch (SubOrderTransitionException $e) {
            return back()->withErrors(['sub_order' => $e->getMessage()]);
        }

        return back()->with('status', 'تحویل زیرسفارش ثبت شد.');
    }

    private function buyer(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
