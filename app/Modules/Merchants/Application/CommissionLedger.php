<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Application;

use App\Models\User;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use App\Shared\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `mer_commissions`.
 *
 * One `pending` commission per paid sub-order attributed to a marketer (through the seller's
 * store profile, falling back to the buyer's registration referral). A self-referral — the
 * marketer is the buyer or the seller — earns nothing. The unique reference and
 * `UNIQUE(sub_order_id, entry_type)` make a replayed `OrderPaid` post once; a reversal is a
 * separate negative posting with its own unique key.
 */
final class CommissionLedger
{
    /**
     * @return array<int, Commission>
     */
    public function credit(OrderPaid $event): array
    {
        return DB::transaction(function () use ($event): array {
            $order = Order::query()->whereKey($event->orderId)->lockForUpdate()->first();

            if ($order === null) {
                return [];
            }

            $buyerId = (int) $order->buyer_user_id;
            $basisPoints = $this->basisPoints();
            $created = [];

            foreach ($event->subOrders as $subOrder) {
                $commission = $this->creditSubOrder(
                    (int) $event->orderId,
                    $buyerId,
                    (int) $subOrder['sub_order_id'],
                    (int) $subOrder['seller_user_id'],
                    (int) $subOrder['total_amount'],
                    $basisPoints,
                );

                if ($commission !== null) {
                    $created[] = $commission;
                }
            }

            $refundedAmount = $order->effectiveRefundedAmount();

            if ($refundedAmount > 0 && $created !== []) {
                $this->reverseLockedOrder($order, $refundedAmount, (int) $event->orderId);
            }

            return $created;
        });
    }

    /** Reverse the commission of one cancelled sub-order in full, once. */
    public function reverseForSubOrder(int $orderId, int $subOrderId): ?Commission
    {
        return DB::transaction(function () use ($orderId, $subOrderId): ?Commission {
            $award = Commission::query()
                ->where('order_id', $orderId)
                ->where('sub_order_id', $subOrderId)
                ->where('entry_type', Commission::ENTRY_AWARD)
                ->first();

            if ($award === null) {
                return null;
            }

            return $this->postReversal($award, (int) $award->amount);
        });
    }

    /**
     * Reverse every commission this order created, once, each with a separate unique key.
     *
     * @return array<int, Commission>
     */
    public function reverseForOrder(int $orderId, ?int $refundAmount = null): array
    {
        return DB::transaction(function () use ($orderId, $refundAmount): array {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            return $this->reverseLockedOrder($order, $refundAmount, $orderId);
        });
    }

    /**
     * @return array<int, Commission>
     */
    private function reverseLockedOrder(?Order $order, ?int $refundAmount, int $orderId): array
    {
        $effectiveRefund = $refundAmount ?? ($order !== null && $order->effectiveRefundedAmount() > 0
            ? $order->effectiveRefundedAmount()
            : null);

        if ($effectiveRefund !== null && $effectiveRefund <= 0) {
            return [];
        }

        $cancelledSubOrderIds = $order === null
            ? []
            : SubOrder::query()
                ->where('order_id', $orderId)
                ->where('status', SubOrder::STATUS_CANCELLED)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

        $awardsQuery = Commission::query()
            ->where('order_id', $orderId)
            ->where('entry_type', Commission::ENTRY_AWARD)
            ->orderBy('id');

        if ($cancelledSubOrderIds !== []) {
            $awardsQuery->whereIn('sub_order_id', $cancelledSubOrderIds);
        }

        $awards = $awardsQuery->get();

        $paidAmount = $order === null ? 0 : (int) $order->paid_amount;
        $reversed = [];

        foreach ($awards as $award) {
            $awardAmount = (int) $award->amount;

            $reverseAmount = $cancelledSubOrderIds !== [] || $effectiveRefund === null || $paidAmount <= 0 || $effectiveRefund >= $paidAmount
                ? $awardAmount
                : min($awardAmount, Money::proportional($awardAmount, $effectiveRefund, $paidAmount));

            if ($reverseAmount <= 0) {
                continue;
            }

            $reversed[] = $this->postReversal($award, $reverseAmount);
        }

        return $reversed;
    }

    private function postReversal(Commission $award, int $reverseAmount): Commission
    {
        return $this->post([
            'marketer_user_id' => $award->marketer_user_id,
            'order_id' => $award->order_id,
            'sub_order_id' => $award->sub_order_id,
            'seller_user_id' => $award->seller_user_id,
            'amount' => -$reverseAmount,
            'entry_type' => Commission::ENTRY_REVERSE,
            'status' => Commission::STATUS_REVERSED,
            'rate_basis_points' => $award->rate_basis_points,
            'reference' => 'commission:sub_order:'.$award->sub_order_id.':reverse',
            'reason_code' => 'order_reversed',
            'created_at' => now(),
        ]);
    }

    private function creditSubOrder(
        int $orderId,
        int $buyerId,
        int $subOrderId,
        int $sellerId,
        int $netTotal,
        int $basisPoints,
    ): ?Commission {
        $marketerId = $this->marketerIdFor($buyerId, $sellerId, $subOrderId);

        if ($marketerId === null) {
            return null;
        }

        $amount = Money::fromToman($netTotal)->percentage($basisPoints)->toToman();

        if ($amount <= 0) {
            return null;
        }

        return $this->post([
            'marketer_user_id' => $marketerId,
            'order_id' => $orderId,
            'sub_order_id' => $subOrderId,
            'seller_user_id' => $sellerId,
            'amount' => $amount,
            'entry_type' => Commission::ENTRY_AWARD,
            'status' => Commission::STATUS_PENDING,
            'rate_basis_points' => $basisPoints,
            'reference' => 'commission:sub_order:'.$subOrderId.':award',
            'reason_code' => 'order_paid',
            'created_at' => now(),
        ]);
    }

    /**
     * The seller's store/supplier attribution first, then the buyer's registration referral.
     * A marketer who is the buyer or the seller of the sub-order, or no longer an active
     * marketer, earns nothing.
     */
    private function marketerIdFor(int $buyerId, int $sellerId, int $subOrderId): ?int
    {
        $sellerRoleCode = SubOrder::query()->whereKey($subOrderId)->value('seller_role_code');

        $sellerMarketerId = MerchantProfile::query()
            ->where('user_id', $sellerId)
            ->where('status', '!=', MerchantProfile::STATUS_REJECTED)
            ->when(
                in_array($sellerRoleCode, ['store', 'supplier'], true),
                static fn ($query) => $query->where('type', $sellerRoleCode),
            )
            ->whereNotNull('marketer_id')
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [MerchantProfile::STATUS_APPROVED])
            ->orderBy('id')
            ->value('marketer_id');

        $candidate = $sellerMarketerId !== null
            ? (int) $sellerMarketerId
            : (int) (User::query()->whereKey($buyerId)->value('referred_by_marketer_id') ?? 0);

        if ($candidate <= 0 || $candidate === $buyerId || $candidate === $sellerId) {
            return null;
        }

        $eligible = User::query()
            ->whereKey($candidate)
            ->where('is_active', true)
            ->whereHas('roles', static fn ($query) => $query->where('code', RoleCode::Marketer->value))
            ->exists();

        if (! $eligible) {
            return null;
        }

        return $candidate;
    }

    private function basisPoints(): int
    {
        $percent = (float) config('merchants.commission_percent', 5);

        return (int) round($percent * 100);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function post(array $attributes): Commission
    {
        try {
            return Commission::query()->create($attributes);
        } catch (UniqueConstraintViolationException) {
            return Commission::query()
                ->where('reference', (string) $attributes['reference'])
                ->firstOrFail();
        }
    }
}
