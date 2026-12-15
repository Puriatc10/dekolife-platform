<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Application;

use App\Models\User;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Orders\Domain\Events\OrderPaid;
use App\Modules\Orders\Domain\Models\Order;
use App\Shared\Money;
use Illuminate\Database\UniqueConstraintViolationException;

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
        $order = Order::query()->whereKey($event->orderId)->first();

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

        return $created;
    }

    /**
     * Reverse every commission this order created, once, each with a separate unique key.
     *
     * @return array<int, Commission>
     */
    public function reverseForOrder(int $orderId): array
    {
        $awards = Commission::query()
            ->where('order_id', $orderId)
            ->where('entry_type', Commission::ENTRY_AWARD)
            ->orderBy('id')
            ->get();

        $reversed = [];

        foreach ($awards as $award) {
            $reversed[] = $this->post([
                'marketer_user_id' => $award->marketer_user_id,
                'order_id' => $award->order_id,
                'sub_order_id' => $award->sub_order_id,
                'seller_user_id' => $award->seller_user_id,
                'amount' => -$award->amount,
                'entry_type' => Commission::ENTRY_REVERSE,
                'status' => Commission::STATUS_REVERSED,
                'rate_basis_points' => $award->rate_basis_points,
                'reference' => 'commission:sub_order:'.$award->sub_order_id.':reverse',
                'reason_code' => 'order_reversed',
                'created_at' => now(),
            ]);
        }

        return $reversed;
    }

    private function creditSubOrder(
        int $orderId,
        int $buyerId,
        int $subOrderId,
        int $sellerId,
        int $netTotal,
        int $basisPoints,
    ): ?Commission {
        $marketerId = $this->marketerIdFor($buyerId, $sellerId);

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
     * A marketer who is the buyer or the seller of the sub-order earns nothing.
     */
    private function marketerIdFor(int $buyerId, int $sellerId): ?int
    {
        $sellerMarketerId = MerchantProfile::query()
            ->where('user_id', $sellerId)
            ->whereNotNull('marketer_id')
            ->orderByDesc('id')
            ->value('marketer_id');

        $candidate = $sellerMarketerId !== null
            ? (int) $sellerMarketerId
            : (int) (User::query()->whereKey($buyerId)->value('referred_by_marketer_id') ?? 0);

        if ($candidate <= 0 || $candidate === $buyerId || $candidate === $sellerId) {
            return null;
        }

        if (! User::query()->whereKey($candidate)->exists()) {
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
