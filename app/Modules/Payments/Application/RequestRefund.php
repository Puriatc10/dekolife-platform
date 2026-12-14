<?php

declare(strict_types=1);

namespace App\Modules\Payments\Application;

use App\Modules\Payments\Domain\Models\Payment;
use App\Modules\Payments\Domain\Models\PaymentRefund;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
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
        return DB::transaction(function () use ($payment, $amount, $reason): PaymentRefund {
            Payment::query()->whereKey($payment->getKey())->lockForUpdate()->first();

            $existing = PaymentRefund::query()
                ->where('payment_id', $payment->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            try {
                return PaymentRefund::query()->create([
                    'public_id' => (string) Str::ulid(),
                    'payment_id' => $payment->getKey(),
                    'order_id' => (int) $payment->order_id,
                    'amount' => $amount,
                    'reason_code' => $reason,
                    'status' => PaymentRefund::STATUS_REQUESTED,
                    'reference' => 'refund:'.$payment->getKey().':'.$reason,
                    'requested_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return PaymentRefund::query()
                    ->where('payment_id', $payment->getKey())
                    ->firstOrFail();
            }
        });
    }
}
