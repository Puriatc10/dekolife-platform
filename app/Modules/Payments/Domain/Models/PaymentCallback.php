<?php

declare(strict_types=1);

namespace App\Modules\Payments\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One callback receipt: a redacted record of what arrived and what the handler concluded
 * (ADR-0014 §2). It stores no card data, token or provider body, only the payload hash and
 * the stable result.
 *
 * @property int $id
 * @property int|null $payment_id
 * @property string|null $reference
 * @property string $payload_hash
 * @property string $result
 * @property string $source
 * @property array<string, mixed>|null $redacted_json
 */
final class PaymentCallback extends Model
{
    public const RESULT_APPLIED = 'applied';

    public const RESULT_DUPLICATE = 'duplicate';

    public const RESULT_LATE_CAPTURE = 'late_capture';

    public const RESULT_MISMATCH = 'mismatch';

    public const RESULT_REJECTED = 'rejected';

    public const RESULT_UNKNOWN = 'unknown';

    protected $table = 'pay_callbacks';

    public $timestamps = false;

    protected $fillable = [
        'payment_id', 'reference', 'payload_hash', 'result', 'source', 'redacted_json', 'received_at',
    ];

    protected function casts(): array
    {
        return ['redacted_json' => 'array', 'received_at' => 'datetime'];
    }
}
