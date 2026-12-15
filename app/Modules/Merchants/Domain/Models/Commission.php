<?php

declare(strict_types=1);

namespace App\Modules\Merchants\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One marketer commission posting: a `pending` award for a paid sub-order, or a separate
 * `reversed` posting with a negative amount. Pending only — no payout and no wallet in MVP.
 *
 * @property int $id
 * @property int $marketer_user_id
 * @property int $order_id
 * @property int $sub_order_id
 * @property int $seller_user_id
 * @property int $amount
 * @property string $entry_type
 * @property string $status
 * @property int $rate_basis_points
 * @property string $reference
 * @property string $reason_code
 * @property Carbon $created_at
 */
final class Commission extends Model
{
    public const ENTRY_AWARD = 'award';

    public const ENTRY_REVERSE = 'reverse';

    public const STATUS_PENDING = 'pending';

    public const STATUS_REVERSED = 'reversed';

    protected $table = 'mer_commissions';

    public $timestamps = false;

    protected $fillable = [
        'marketer_user_id', 'order_id', 'sub_order_id', 'seller_user_id', 'amount',
        'entry_type', 'status', 'rate_basis_points', 'reference', 'reason_code', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'marketer_user_id' => 'integer',
            'order_id' => 'integer',
            'sub_order_id' => 'integer',
            'seller_user_id' => 'integer',
            'amount' => 'integer',
            'rate_basis_points' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function marketer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marketer_user_id');
    }
}
