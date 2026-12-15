<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A refund instruction for money that was verified but cannot fund an order: a late capture
 * after expiry or a captured amount that does not match the stored intent (ADR-0014 §6/§7,
 * DEC-112).
 *
 * It is a **posting**, separate from the capture: `payment_id` is unique, so two callbacks,
 * two sweeps or a retried job can only ever produce one refund row per payment. The
 * deterministic `reference` is the same idempotency seam the stock movement table uses.
 *
 * @property int $id
 * @property string $public_id
 * @property int $payment_id
 * @property int $order_id
 * @property int $amount
 * @property string $reason_code
 * @property string $status
 * @property string $reference
 * @property Carbon $requested_at
 * @property Carbon|null $processed_at
 */
final class PaymentRefund extends Model
{
    public const REASON_LATE_CAPTURE = 'late_capture';

    public const REASON_MISMATCH = 'mismatch';

    public const REASON_CANCELLATION = 'cancellation';

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PENDING_MANUAL = 'pending_manual';

    public const STATUS_FAILED = 'failed';

    protected $table = 'pay_refunds';

    protected $fillable = [
        'public_id', 'payment_id', 'order_id', 'amount', 'reason_code', 'status',
        'reference', 'requested_at', 'processed_at',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'requested_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
