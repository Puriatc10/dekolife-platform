<?php

declare(strict_types=1);

namespace App\Modules\Orders\Application;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Orders\Domain\Exceptions\SubOrderTransitionException;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\OrderStatusHistory;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Modules\Payments\Application\RequestRefund;
use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use App\Shared\Commerce\TransactionalCommand;
use Illuminate\Support\Carbon;

/**
 * The simple week-5 sub-order fulfilment machine.
 *
 * Allowed transitions only: paid -> confirmed -> shipped (waybill required) -> delivered,
 * plus the admin paid-cancellation exception paid -> cancelled with one refund. Every other
 * transition is refused with 409. Each transition locks parent then child, writes one history
 * row (actor + time) and refreshes the parent projection.
 */
final class FulfilmentService
{
    /** @var array<string, array<int, string>> */
    public const ALLOWED_TRANSITIONS = [
        SubOrder::STATUS_PAID => [SubOrder::STATUS_CONFIRMED, SubOrder::STATUS_CANCELLED],
        SubOrder::STATUS_CONFIRMED => [SubOrder::STATUS_SHIPPED],
        SubOrder::STATUS_SHIPPED => [SubOrder::STATUS_DELIVERED],
    ];

    public function __construct(
        private readonly TransactionalCommand $commands,
        private readonly OrderStatusProjector $projector,
        private readonly RequestRefund $refunds,
        private readonly AuditLogger $audit,
    ) {}

    public function confirm(User $supplier, SubOrder $subOrder): SubOrder
    {
        $actor = $this->assertSupplierOwns($supplier, $subOrder);

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_CONFIRMED,
            OrderStatusHistory::ACTOR_SUPPLIER,
            (int) $actor->getKey(),
            'supplier_confirmed',
        );
    }

    public function ship(User $supplier, SubOrder $subOrder, string $waybillNumber): SubOrder
    {
        $actor = $this->assertSupplierOwns($supplier, $subOrder);

        $waybill = preg_replace('/^[\s\p{Z}\p{C}]+|[\s\p{Z}\p{C}]+$/u', '', $waybillNumber) ?? trim($waybillNumber);

        if ($waybill === '' || preg_match('/[\p{Cc}]/u', $waybill) === 1 || mb_strlen($waybill) > 64) {
            throw new SubOrderTransitionException(
                'شمارهٔ بارنامه برای ارسال الزامی است.',
                'waybill_required',
                ['sub_order_id' => (int) $subOrder->getKey()],
            );
        }

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_SHIPPED,
            OrderStatusHistory::ACTOR_SUPPLIER,
            (int) $actor->getKey(),
            'supplier_shipped',
            ['waybill_number' => $waybill],
        );
    }

    public function deliver(User $actor, SubOrder $subOrder): SubOrder
    {
        $freshActor = $this->requireActiveUser($actor);
        $isAdmin = $this->hasLiveRole($freshActor, RoleCode::Admin);
        $order = Order::query()->whereKey($subOrder->order_id)->firstOrFail();

        if (! $isAdmin && (int) $order->buyer_user_id !== (int) $freshActor->getKey()) {
            abort(404);
        }

        $actorType = $isAdmin
            ? OrderStatusHistory::ACTOR_ADMIN
            : OrderStatusHistory::ACTOR_BUYER;

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_DELIVERED,
            $actorType,
            (int) $freshActor->getKey(),
            $isAdmin ? 'admin_delivered' : 'buyer_delivered',
        );
    }

    /** Admin-only exception path: paid -> cancelled with exactly one refund and one reversal. */
    public function cancel(User $admin, SubOrder $subOrder): SubOrder
    {
        $freshAdmin = $this->requireActiveUser($admin);

        if (! $this->hasLiveRole($freshAdmin, RoleCode::Admin)) {
            abort(403);
        }

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_CANCELLED,
            OrderStatusHistory::ACTOR_ADMIN,
            (int) $freshAdmin->getKey(),
            'admin_cancelled',
            [],
            true,
        );
    }

    private function assertSupplierOwns(User $supplier, SubOrder $subOrder): User
    {
        $freshSupplier = $this->requireActiveUser($supplier);

        if (! $this->hasLiveRole($freshSupplier, RoleCode::Supplier)) {
            abort(403);
        }

        if ((int) $subOrder->seller_user_id !== (int) $freshSupplier->getKey()) {
            abort(404);
        }

        return $freshSupplier;
    }

    private function requireActiveUser(User $actor): User
    {
        $fresh = User::query()
            ->whereKey($actor->getKey())
            ->where('is_active', true)
            ->first();

        if ($fresh === null) {
            abort(403);
        }

        return $fresh;
    }

    private function hasLiveRole(User $actor, RoleCode $role): bool
    {
        return $actor->roles()->where('code', $role->value)->exists();
    }

    private function assertActorMayTransition(string $actorType, int $actorId, Order $order, SubOrder $locked): void
    {
        $actor = User::query()
            ->whereKey($actorId)
            ->where('is_active', true)
            ->first();

        if ($actor === null) {
            abort(403);
        }

        if ($actorType === OrderStatusHistory::ACTOR_SUPPLIER) {
            if (! $this->hasLiveRole($actor, RoleCode::Supplier)) {
                abort(403);
            }

            if ((int) $locked->seller_user_id !== (int) $actor->getKey()) {
                abort(404);
            }

            return;
        }

        if ($actorType === OrderStatusHistory::ACTOR_ADMIN) {
            if (! $this->hasLiveRole($actor, RoleCode::Admin)) {
                abort(403);
            }

            return;
        }

        if ((int) $order->buyer_user_id !== (int) $actor->getKey()) {
            abort(404);
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function transition(
        SubOrder $subOrder,
        string $to,
        string $actorType,
        int $actorId,
        string $reasonCode,
        array $metadata = [],
        bool $refundOnCancel = false,
    ): SubOrder {
        return $this->commands->run(function () use ($subOrder, $to, $actorType, $actorId, $reasonCode, $metadata, $refundOnCancel): SubOrder {
            $order = Order::query()->whereKey($subOrder->order_id)->lockForUpdate()->firstOrFail();
            $locked = SubOrder::query()
                ->whereKey($subOrder->getKey())
                ->where('order_id', $order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertActorMayTransition($actorType, $actorId, $order, $locked);

            $appliedPayment = Payment::query()
                ->where('order_id', $order->getKey())
                ->where('application_status', Payment::APPLICATION_APPLIED)
                ->where('status', Payment::STATUS_CAPTURED)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (
                in_array($order->payment_status, [Order::PAYMENT_UNPAID, Order::PAYMENT_REFUNDED], true)
                || in_array($order->status, [Order::STATUS_AWAITING_PAYMENT, Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true)
                || ($appliedPayment !== null && PaymentRefund::query()
                    ->where('payment_id', $appliedPayment->getKey())
                    ->where('reason_code', '!=', PaymentRefund::REASON_CANCELLATION)
                    ->exists())
            ) {
                throw new SubOrderTransitionException(
                    'این سفارش در وضعیت مجاز برای پردازش نیست.',
                    'order_transition_not_allowed',
                    ['order_status' => $order->status, 'payment_status' => $order->payment_status, 'sub_order_id' => (int) $locked->getKey()],
                );
            }

            $from = (string) $locked->status;

            if (! in_array($to, self::ALLOWED_TRANSITIONS[$from] ?? [], true)) {
                throw new SubOrderTransitionException(
                    'این تغییر وضعیت زیرسفارش مجاز نیست.',
                    'order_transition_not_allowed',
                    ['from' => $from, 'to' => $to, 'sub_order_id' => (int) $locked->getKey()],
                );
            }

            $now = Carbon::now();
            $attributes = ['status' => $to, 'updated_at' => $now];

            if ($to === SubOrder::STATUS_CONFIRMED) {
                $attributes['confirmed_at'] = $now;
            } elseif ($to === SubOrder::STATUS_SHIPPED) {
                $attributes['shipped_at'] = $now;
                $attributes['waybill_number'] = $metadata['waybill_number'] ?? $locked->waybill_number;
            } elseif ($to === SubOrder::STATUS_DELIVERED) {
                $attributes['delivered_at'] = $now;
            } elseif ($to === SubOrder::STATUS_CANCELLED) {
                $attributes['cancelled_at'] = $now;
            }

            $locked->forceFill($attributes)->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->getKey(),
                'sub_order_id' => $locked->getKey(),
                'from_status' => $from,
                'to_status' => $to,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'reason_code' => $reasonCode,
                'transition_key' => 'sub_order:'.$locked->getKey().':'.$from.':'.$to,
                'occurred_at' => $now,
                'metadata_json' => $metadata === [] ? null : $metadata,
            ]);

            $refund = null;

            if ($refundOnCancel) {
                if ($appliedPayment === null) {
                    throw new SubOrderTransitionException(
                        'پرداخت واجد شرایط برای بازگشت وجه یافت نشد.',
                        'paid_payment_not_found',
                        ['order_id' => (int) $order->getKey(), 'sub_order_id' => (int) $locked->getKey()],
                    );
                }

                $cancelledTotal = (int) SubOrder::query()
                    ->where('order_id', $order->getKey())
                    ->where('status', SubOrder::STATUS_CANCELLED)
                    ->sum('total_amount');

                $refund = $this->refunds->requestForSubOrderCancellation($appliedPayment, $order, $locked, $cancelledTotal);
            }

            $status = $this->projector->sync($order);

            if ($refund !== null) {
                $paymentStatus = ($status === Order::STATUS_CANCELLED || (int) $refund->amount >= (int) $order->paid_amount)
                    ? Order::PAYMENT_REFUNDED
                    : Order::PAYMENT_PARTIALLY_REFUNDED;

                $orderUpdate = ['payment_status' => $paymentStatus, 'updated_at' => $now];

                if ($status === Order::STATUS_CANCELLED && $order->cancelled_at === null) {
                    $orderUpdate['cancelled_at'] = $now;
                }

                $order->forceFill($orderUpdate)->save();
            } elseif ($status === Order::STATUS_CANCELLED && $order->cancelled_at === null) {
                $order->forceFill(['cancelled_at' => $now])->save();
            }

            $this->audit->log('orders.sub_order.'.$to, [
                'order_id' => (int) $order->getKey(),
                'sub_order_id' => (int) $locked->getKey(),
                'from' => $from,
                'to' => $to,
                'actor_id' => $actorId,
                'waybill_number' => $metadata['waybill_number'] ?? null,
            ], $locked);

            return $locked->fresh();
        });
    }
}
