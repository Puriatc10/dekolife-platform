<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain\Models;

use App\Models\User;
use App\Modules\Orders\Domain\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * One payment intent for one order (ADR-0014 §1).
 *
 * Two facts live here and are deliberately separate: the **money fact** (`status`,
 * `captured_amount`, `gateway_reference`) and the **application fact** (`application_status`).
 * A verified capture may be real money that was never applied to the order — `late_capture` —
 * and the order must stay expired.
 *
 * @property int $id
 * @property string $public_id
 * @property string $reference
 * @property int $order_id
 * @property int $buyer_user_id
 * @property string $gateway_key
 * @property string $currency
 * @property int $amount
 * @property string|null $authority
 * @property string|null $gateway_reference
 * @property string $status
 * @property string $application_status
 * @property int|null $captured_amount
 * @property string $idempotency_key
 * @property string|null $redirect_url
 * @property Carbon $initiated_at
 * @property Carbon|null $captured_at
 * @property Carbon|null $expires_at
 */
final class Payment extends Model
{
    public const STATUS_INITIATED = 'initiated';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CAPTURED = 'captured';

    public const STATUS_MISMATCH = 'mismatch';

    public const STATUS_FAILED = 'failed';

    public const APPLICATION_UNAPPLIED = 'unapplied';

    public const APPLICATION_APPLIED = 'applied';

    public const APPLICATION_LATE_CAPTURE = 'late_capture';

    protected $table = 'pay_payments';

    protected $fillable = [
        'public_id', 'reference', 'order_id', 'buyer_user_id', 'gateway_key', 'currency',
        'amount', 'authority', 'gateway_reference', 'status', 'application_status',
        'captured_amount', 'idempotency_key', 'redirect_url', 'initiated_at', 'captured_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'captured_amount' => 'integer',
            'initiated_at' => 'datetime',
            'captured_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    /** @return HasOne<PaymentRefund, $this> */
    public function refund(): HasOne
    {
        return $this->hasOne(PaymentRefund::class);
    }

    public function isApplied(): bool
    {
        return $this->application_status === self::APPLICATION_APPLIED;
    }

    public static function newReference(): string
    {
        return 'PAY-'.Str::ulid();
    }
}
