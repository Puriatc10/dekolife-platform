<?php

declare(strict_types=1);

namespace App\Modules\Loyalty\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One append-only points movement. A balance is the SUM of a user's rows — there is no counter
 * to drift (BR-LOY-11).
 *
 * @property int $id
 * @property int $user_id
 * @property int $points
 * @property string $entry_type
 * @property string $reason_code
 * @property string $reference
 * @property string|null $source_type
 * @property int|null $source_id
 * @property Carbon $created_at
 */
final class PointEntry extends Model
{
    public const TYPE_AWARD = 'award';

    public const TYPE_REVERSE = 'reverse';

    public const TYPE_MANUAL_ADJUST = 'manual_adjust';

    protected $table = 'loy_point_entries';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'points', 'entry_type', 'reason_code', 'reference',
        'source_type', 'source_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'source_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
