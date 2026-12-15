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
        $this->assertSupplierOwns($supplier, $subOrder);

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_CONFIRMED,
            OrderStatusHistory::ACTOR_SUPPLIER,
            (int) $supplier->getKey(),
            'supplier_confirmed',
        );
    }

    public function ship(User $supplier, SubOrder $subOrder, string $waybillNumber): SubOrder
    {
        $this->assertSupplierOwns($supplier, $subOrder);

        $waybill = trim($waybillNumber);

        if ($waybill === '' || mb_strlen($waybill) > 64) {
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
            (int) $supplier->getKey(),
            'supplier_shipped',
            ['waybill_number' => $waybill],
        );
    }

    public function deliver(User $actor, SubOrder $subOrder): SubOrder
    {
        $order = Order::query()->whereKey($subOrder->order_id)->firstOrFail();

        if (! $actor->isAdmin()) {
            if ((int) $order->buyer_user_id !== (int) $actor->getKey()) {
                abort(404);
            }
        }

        $actorType = $actor->isAdmin()
            ? OrderStatusHistory::ACTOR_ADMIN
            : OrderStatusHistory::ACTOR_BUYER;

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_DELIVERED,
            $actorType,
            (int) $actor->getKey(),
            'buyer_delivered',
        );
    }

    /** Admin-only exception path: paid -> cancelled with exactly one refund and one reversal. */
    public function cancel(User $admin, SubOrder $subOrder): SubOrder
    {
        if (! $admin->isAdmin()) {
            abort(403);
        }

        return $this->transition(
            $subOrder,
            SubOrder::STATUS_CANCELLED,
            OrderStatusHistory::ACTOR_ADMIN,
            (int) $admin->getKey(),
            'admin_cancelled',
            [],
            true,
        );
    }

    private function assertSupplierOwns(User $supplier, SubOrder $subOrder): void
    {
        if (! $supplier->hasRole(RoleCode::Supplier)) {
            abort(403);
        }

        if ((int) $subOrder->seller_user_id !== (int) $supplier->getKey()) {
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

            if ($refundOnCancel) {
                $payment = Payment::query()
                    ->where('order_id', $order->getKey())
                    ->where('application_status', Payment::APPLICATION_APPLIED)
                    ->where('status', Payment::STATUS_CAPTURED)
                    ->orderBy('id')
                    ->first();

                if ($payment === null) {
                    throw new SubOrderTransitionException(
                        'پرداخت واجد شرایط برای بازگشت وجه یافت نشد.',
                        'paid_payment_not_found',
                        ['order_id' => (int) $order->getKey(), 'sub_order_id' => (int) $locked->getKey()],
                    );
                }

                $this->refunds->request($payment, (int) $locked->total_amount, PaymentRefund::REASON_CANCELLATION);
            }

            $status = $this->projector->sync($order);

            if ($status === Order::STATUS_CANCELLED && $order->cancelled_at === null) {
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
