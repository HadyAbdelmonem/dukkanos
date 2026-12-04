<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One (cheque, document) allocation (F9.5, E9.8): a received
 * cheque allocates to the customer's POSTED sales invoices, an
 * issued cheque to the supplier's POSTED purchase invoices —
 * the same shape as the F5.6 payment allocations, but a cheque
 * is not a Payment (payment_allocations.payment_id is
 * non-nullable), so the allocations live here. The invoice's
 * outstanding drops by the active allocations: receiving a
 * cheque settles the invoice at once, like a receipt, and a
 * bounce/return/cancel reverses the rows, restoring the
 * receivable. The allocatable_id is a string — the SQLite TEXT
 * pitfall applies (cast ids).
 *
 * @property int $id
 * @property int $cheque_id
 * @property string $allocatable_type
 * @property string $allocatable_id
 * @property string $allocated_amount
 * @property string $status
 */
#[Fillable(['cheque_id', 'allocatable_type', 'allocatable_id', 'allocated_amount', 'status'])]
final class ChequeAllocation extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVERSED = 'reversed';

    protected function casts(): array
    {
        return [
            'allocated_amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Cheque, $this> */
    public function cheque(): BelongsTo
    {
        return $this->belongsTo(Cheque::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
