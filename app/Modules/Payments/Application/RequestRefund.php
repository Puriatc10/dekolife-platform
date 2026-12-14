<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Support\Str;

/**
 * The single writer of `pay_refunds` (ADR-0014 §6/§7, DEC-112, RV-12).
 *
 * A refund is a **separate posting** from the capture, and `firstOrCreate` on the unique
 * `payment_id` is what makes "two jobs cannot double refund" true even if one of them runs
 * outside the capture transaction later. The deterministic `reference` gives Finance the same
 * idempotency key a retried posting needs.
 *
 * The row is an *instruction*: the provider call and its `completed`/`pending_manual` outcome
 * belong to the refund worker, not to the callback that discovered the money.
 */
final class RequestRefund
{
    public function request(Payment $payment, int $amount, string $reason): PaymentRefund
    {
        $refund = PaymentRefund::query()->firstOrCreate(
            ['payment_id' => $payment->getKey()],
            [
                'public_id' => (string) Str::ulid(),
                'order_id' => (int) $payment->order_id,
                'amount' => $amount,
                'reason_code' => $reason,
                'status' => PaymentRefund::STATUS_REQUESTED,
                'reference' => 'refund:'.$payment->getKey().':'.$reason,
                'requested_at' => now(),
            ],
        );

        return $refund;
    }
}
