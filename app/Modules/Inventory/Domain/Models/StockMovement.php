<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Append-only stock change (REQ-STK-002 acceptance 3: «هر اصلاح دلیل ثبت می‌کند»).
 *
 * A row records the delta, the reason, who did it and the balance it produced. Corrections are
 * new rows; nothing here is ever updated, so a dispute can be reconstructed line by line.
 *
 * @property int $id
 * @property int $stock_item_id
 * @property int|null $reservation_id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $warehouse_id
 * @property int $delta
 * @property string $reason_code
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $actor_id
 * @property int $on_hand_after
 * @property int $reserved_after
 * @property Carbon $created_at
 */
final class StockMovement extends Model
{
    public const REASON_RESTOCK = 'restock';

    public const REASON_CORRECTION = 'correction';

    public const REASON_IMPORT = 'import';

    public const REASON_SALE = 'sale';

    public const REASON_RETURN = 'return';

    public const REASON_RESERVATION = 'reservation';

    public const REASON_RELEASE = 'release';

    /** @var array<int, string> */
    public const REASONS = [
        self::REASON_RESTOCK, self::REASON_CORRECTION, self::REASON_IMPORT,
        self::REASON_SALE, self::REASON_RETURN, self::REASON_RESERVATION, self::REASON_RELEASE,
    ];

    protected $table = 'stk_stock_movements';

    public $timestamps = false;

    protected $fillable = [
        'stock_item_id', 'reservation_id', 'product_id', 'variant_id', 'warehouse_id', 'delta',
        'reason_code', 'reference', 'note', 'actor_id', 'on_hand_after', 'reserved_after', 'created_at',
    ];

    protected function casts(): array
    {
        return ['delta' => 'integer', 'on_hand_after' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
