<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use Database\Factories\PaymentAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One (payment, document) allocation (F5.6).
 * Two allocations from the same payment to
 * the same document are merged into one row
 * by the action.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $allocatable_type
 * @property string $allocatable_id
 * @property string $allocated_amount
 * @property string $status
 * @property int|null $reversed_by_id
 */
#[Fillable(['payment_id', 'allocatable_type', 'allocatable_id', 'allocated_amount', 'status', 'reversed_by_id'])]
final class PaymentAllocation extends Model
{
    /** @use HasFactory<PaymentAllocationFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVERSED = 'reversed';

    /** @var array<string, string> */
    protected $casts = [
        'allocated_amount' => 'decimal:4',
    ];

    protected static function newFactory(): PaymentAllocationFactory
    {
        return PaymentAllocationFactory::new();
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
