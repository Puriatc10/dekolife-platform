<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers\Buyer;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Loyalty\Application\TierDiscount;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Buyer panel: own orders, per-supplier status, points and mark-delivered. */
final class OrderController
{
    public function __construct(
        private readonly FulfilmentService $fulfilment,
        private readonly PointsLedger $points,
        private readonly TierDiscount $tiers,
    ) {}

    public function index(Request $request): View
    {
        $buyer = $this->buyer($request);

        $orders = Order::query()
            ->where('buyer_user_id', $buyer->getKey())
            ->orderByDesc('id')
            ->paginate(20);

        return view('orders::buyer.orders.index', [
            'orders' => $orders,
            'routePrefix' => $this->routePrefix($buyer),
            ...$this->pointsContext($buyer),
        ]);
    }

    public function show(Request $request, int $order): View
    {
        $buyer = $this->buyer($request);

        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $buyer->getKey())
            ->with(['subOrders.items.product.media'])
            ->firstOrFail();

        return view('orders::buyer.orders.show', [
            'order' => $model,
            'routePrefix' => $this->routePrefix($buyer),
            ...$this->pointsContext($buyer),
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

    private function routePrefix(User $buyer): string
    {
        return $buyer->activeRoleCode() === RoleCode::Store ? 'store.orders' : 'account.orders';
    }

    /** @return array{pointsBalance: int, tierPercent: int} */
    private function pointsContext(User $buyer): array
    {
        $balance = $this->points->balanceFor($buyer);
        $band = $this->tiers->bandFor($balance);

        return [
            'pointsBalance' => $balance,
            'tierPercent' => $band === null ? 0 : intdiv($band['basis_points'], 100),
        ];
    }
}
