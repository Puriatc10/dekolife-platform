<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A physical stock location. One default warehouse exists from the first stock write; the
 * supplier form does not ask which warehouse until the client runs more than one (پیوست ۱۱
 * بند ۱ speaks of «انبار» singular, REQ-STK-001 of per-warehouse balances).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_default
 */
final class Warehouse extends Model
{
    protected $table = 'stk_warehouses';

    protected $fillable = ['code', 'name', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** The warehouse supplier/admin stock edits land in. Created on first use, atomically. */
    public static function default(): self
    {
        return self::query()->firstOrCreate(
            ['code' => 'main'],
            ['name' => 'انبار مرکزی', 'is_default' => true],
        );
    }
}
