<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per website sale reference. The unique reference is the
 * idempotency guard: a retried request returns this stored outcome instead
 * of selling the same unit twice.
 *
 * @property int $id
 * @property int $business_id
 * @property string $reference
 * @property string $status
 * @property int|null $invoice_id
 * @property string|null $reason
 * @property array|null $result
 */
final class BridgeReceipt extends Model
{
    protected $table = 'bridge_receipts';

    protected $fillable = [
        'business_id', 'reference', 'status', 'invoice_id', 'reason', 'request_hash', 'result',
    ];

    protected function casts(): array
    {
        return ['result' => 'array'];
    }
}
