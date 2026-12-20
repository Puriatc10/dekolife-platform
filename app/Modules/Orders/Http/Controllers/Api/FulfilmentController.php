<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers\Api;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Orders\Application\FulfilmentService;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Supplier confirm/ship, buyer/admin deliver and admin exception cancel endpoints. */
final class FulfilmentController
{
    public function __construct(private readonly FulfilmentService $fulfilment) {}

    /** GET /api/v1/supplier/sub-orders */
    public function supplierIndex(Request $request): JsonResponse
    {
        $supplier = $this->supplier($request);

        $subOrders = SubOrder::query()
            ->where('seller_user_id', $supplier->getKey())
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $subOrders->map(fn (SubOrder $s): array => $this->present($s))->all()]);
    }

    /** GET /api/v1/supplier/sub-orders/{subOrder} — a foreign id is 404. */
    public function supplierShow(Request $request, int $subOrder): JsonResponse
    {
        $supplier = $this->supplier($request);

        $model = SubOrder::query()
            ->whereKey($subOrder)
            ->where('seller_user_id', $supplier->getKey())
            ->firstOrFail();

        return response()->json(['data' => $this->present($model)]);
    }

    /** POST /api/v1/supplier/sub-orders/{subOrder}/confirm */
    public function confirm(Request $request, int $subOrder): JsonResponse
    {
        $supplier = $this->supplier($request);
        $model = $this->scopedForSupplier($supplier, $subOrder);

        return response()->json(['data' => $this->present($this->fulfilment->confirm($supplier, $model))]);
    }

    /** POST /api/v1/supplier/sub-orders/{subOrder}/ship */
    public function ship(Request $request, int $subOrder): JsonResponse
    {
        $supplier = $this->supplier($request);
        $model = $this->scopedForSupplier($supplier, $subOrder);

        $data = $request->validate([
            'waybill_number' => ['required', 'string', 'max:64'],
        ]);

        return response()->json([
            'data' => $this->present($this->fulfilment->ship($supplier, $model, (string) $data['waybill_number'])),
        ]);
    }

    /** POST /api/v1/orders/sub-orders/{subOrder}/deliver — buyer of the parent or an admin. */
    public function deliver(Request $request, int $subOrder): JsonResponse
    {
        $actor = $this->activeUser($request);
        $model = SubOrder::query()->whereKey($subOrder)->firstOrFail();

        return response()->json(['data' => $this->present($this->fulfilment->deliver($actor, $model))]);
    }

    /** POST /api/v1/admin/sub-orders/{subOrder}/cancel — admin-only paid cancellation. */
    public function cancel(Request $request, int $subOrder): JsonResponse
    {
        $admin = $this->activeUser($request);

        if (! $admin->isAdmin()) {
            abort(403);
        }

        $model = SubOrder::query()->whereKey($subOrder)->firstOrFail();

        return response()->json(['data' => $this->present($this->fulfilment->cancel($admin, $model))]);
    }

    private function scopedForSupplier(User $supplier, int $subOrder): SubOrder
    {
        return SubOrder::query()
            ->whereKey($subOrder)
            ->where('seller_user_id', $supplier->getKey())
            ->firstOrFail();
    }

    private function supplier(Request $request): User
    {
        $user = $this->activeUser($request);

        if (! $user->hasRole(RoleCode::Supplier)) {
            abort(403);
        }

        return $user;
    }

    private function activeUser(Request $request): User
    {
        $user = $this->user($request);

        $active = User::query()
            ->whereKey($user->getKey())
            ->where('is_active', true)
            ->first();

        if ($active === null) {
            abort(403);
        }

        return $active;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @return array<string, mixed> */
    private function present(SubOrder $sub): array
    {
        return [
            'public_id' => $sub->public_id,
            'sub_order_number' => $sub->sub_order_number,
            'order_id' => (int) $sub->order_id,
            'seller_name' => $sub->seller_name_snapshot,
            'status' => $sub->status,
            'delivery_address' => $sub->order?->address_snapshot_json,
            'waybill_number' => $sub->waybill_number,
            'confirmed_at' => $sub->confirmed_at?->toIso8601String(),
            'shipped_at' => $sub->shipped_at?->toIso8601String(),
            'delivered_at' => $sub->delivered_at?->toIso8601String(),
            'cancelled_at' => $sub->cancelled_at?->toIso8601String(),
        ];
    }
}
