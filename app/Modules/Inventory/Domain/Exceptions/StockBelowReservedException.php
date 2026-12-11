<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Exceptions;

use App\Shared\Commerce\CommerceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A stock correction that would leave fewer physical units than are already held for unpaid
 * buyers (DEC-103, ADR-0013 §4).
 *
 * The context lists the offending holds — order, buyer and expiry — so the actor resolves them
 * through the audited cancellation/rebalance path instead of editing around the guard.
 */
final class StockBelowReservedException extends CommerceException
{
    /**
     * @param  array<int, array<string, int|null|string>>  $holds
     */
    public function __construct(array $holds)
    {
        parent::__construct(
            'موجودی فیزیکی نمی‌تواند کمتر از مقدار رزروشده برای سفارش‌های پرداخت‌نشده شود.',
            'stock_below_reserved',
            Response::HTTP_CONFLICT,
            ['holds' => $holds],
        );
    }
}
