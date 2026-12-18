<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Orders\Domain\Models\Order;
use Illuminate\View\View;

/** Admin read-only orders list and detail. */
final class OrderController
{
    public function index(): View
    {
        $orders = Order::query()
            ->with('buyer')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin::orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(int $order): View
    {
        $model = Order::query()
            ->with(['buyer', 'subOrders.items'])
            ->findOrFail($order);

        return view('admin::orders.show', [
            'order' => $model,
        ]);
    }
}
