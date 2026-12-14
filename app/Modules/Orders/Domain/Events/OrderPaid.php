<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Events;

/**
 * `OrderPaid` — the exact full capture was applied to a live order, stock was committed and
 * O-02/S-02 committed (docs/architecture/commerce-domain-events.md §2).
 *
 * Listener-ready and intentionally unconsumed in this slice. It carries no Eloquent model, no
 * gateway authority and no address, only the ids and integer-Toman amounts a consumer needs.
 */
final readonly class OrderPaid
{
    /**
     * @param  array<int, array{sub_order_id: int, seller_user_id: int, total_amount: int}>  $subOrders
     */
    public function __construct(
        public int $orderId,
        public int $paymentId,
        public int $paidAmount,
        public string $paidAt,
        public array $subOrders,
    ) {}
}
