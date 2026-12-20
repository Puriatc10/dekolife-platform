<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers\Api;

use App\Models\User;
use App\Modules\Orders\Application\CheckoutService;
use App\Modules\Orders\Domain\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Checkout and order reading for the buyer.
 *
 * The body of `place` carries an idempotency key and the quote hash the buyer acknowledged —
 * never an amount. Ownership is resolved by `buyer_user_id`, so a foreign order is a 404 rather
 * than a 403 that would confirm the order exists.
 */
final class OrderController
{
    public function __construct(private readonly CheckoutService $checkout) {}

    /** POST /api/v1/checkout */
    public function place(Request $request): JsonResponse
    {
        $data = $request->validate(array_merge([
            'idempotency_key' => ['required', 'string', 'max:128'],
            'quote_hash' => ['required', 'string', 'size:64'],
        ], CheckoutService::deliveryRules()), CheckoutService::deliveryMessages());

        $order = $this->checkout->place(
            $this->user($request),
            (string) $data['idempotency_key'],
            (string) $data['quote_hash'],
            $request->all(),
            CheckoutService::deliverySnapshot($data),
        );

        return response()->json(['data' => $this->present($order)], 201);
    }

    /** GET /api/v1/orders */
    public function index(Request $request): JsonResponse
    {
        $orders = Order::query()
            ->where('buyer_user_id', $this->user($request)->getKey())
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $orders->map(fn (Order $order): array => $this->present($order))->all()]);
    }

    /** GET /api/v1/orders/{order} — a foreign order is a 404, never a 403. */
    public function show(Request $request, int $order): JsonResponse
    {
        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $this->user($request)->getKey())
            ->with(['subOrders.items', 'items'])
            ->firstOrFail();

        return response()->json(['data' => $this->present($model, detailed: true)]);
    }

    /** POST /api/v1/orders/{order}/cancel */
    public function cancel(Request $request, int $order): JsonResponse
    {
        $model = Order::query()
            ->whereKey($order)
            ->where('buyer_user_id', $this->user($request)->getKey())
            ->firstOrFail();

        return response()->json(['data' => $this->present($this->checkout->cancel($this->user($request), $model))]);
    }

    /** @return array<string, mixed> */
    private function present(Order $order, bool $detailed = false): array
    {
        $payload = [
            'public_id' => $order->public_id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'fulfilment_status' => $order->fulfilment_status,
            'currency' => $order->currency,
            'items_subtotal_amount' => $order->items_subtotal_amount,
            'loyalty_discount_amount' => $order->loyalty_discount_amount,
            'shipping_total_amount' => $order->shipping_total_amount,
            'grand_total_amount' => $order->grand_total_amount,
            'delivery_address' => $order->address_snapshot_json,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
        ];

        if (! $detailed) {
            return $payload;
        }

        $payload['sub_orders'] = $order->subOrders->map(static fn ($sub): array => [
            'public_id' => $sub->public_id,
            'sub_order_number' => $sub->sub_order_number,
            'seller_name' => $sub->seller_name_snapshot,
            'status' => $sub->status,
            'waybill_number' => $sub->waybill_number,
            'confirmed_at' => $sub->confirmed_at?->toIso8601String(),
            'shipped_at' => $sub->shipped_at?->toIso8601String(),
            'delivered_at' => $sub->delivered_at?->toIso8601String(),
            'goods_subtotal_amount' => $sub->goods_subtotal_amount,
            'loyalty_discount_amount' => $sub->loyalty_discount_amount,
            'total_amount' => $sub->total_amount,
            'items' => $sub->items->map(static fn ($item): array => [
                'product_title' => $item->product_title_snapshot,
                'variant_title' => $item->variant_title_snapshot,
                'sku' => $item->sku_snapshot,
                'quantity' => $item->quantity,
                'resolved_unit_amount' => $item->resolved_unit_amount,
                'line_subtotal_amount' => $item->line_subtotal_amount,
                'loyalty_discount_amount' => $item->loyalty_discount_amount,
                'line_total_amount' => $item->line_total_amount,
            ])->all(),
        ])->all();

        return $payload;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
