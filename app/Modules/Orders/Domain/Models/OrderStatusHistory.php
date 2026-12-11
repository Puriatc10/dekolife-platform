<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only state evidence (ADR-0012 §6). No row is ever updated or deleted: a correction is
 * a new legal transition with a reason.
 *
 * `transition_key` is unique, which is what makes a replayed command return the recorded
 * result instead of writing a second history row.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $sub_order_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string $actor_type
 * @property int|null $actor_id
 * @property string|null $reason_code
 * @property string|null $reason_text
 * @property string|null $request_id
 * @property string $transition_key
 * @property int|null $from_lock_version
 * @property int|null $to_lock_version
 * @property array<string, mixed>|null $metadata_json
 * @property Carbon $occurred_at
 */
final class OrderStatusHistory extends Model
{
    public const ACTOR_BUYER = 'buyer';

    public const ACTOR_SUPPLIER = 'supplier';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_SYSTEM = 'system';

    protected $table = 'ord_order_status_history';

    public $timestamps = false;

    protected $fillable = [
        'order_id', 'sub_order_id', 'from_status', 'to_status', 'actor_type', 'actor_id',
        'reason_code', 'reason_text', 'request_id', 'transition_key', 'from_lock_version',
        'to_lock_version', 'metadata_json', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'actor_id' => 'integer',
            'from_lock_version' => 'integer',
            'to_lock_version' => 'integer',
            'metadata_json' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<SubOrder, $this> */
    public function subOrder(): BelongsTo
    {
        return $this->belongsTo(SubOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
