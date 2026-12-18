<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Dates\SerializesBusinessTime;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\InternalTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * An internal transfer between two cash
 * accounts (F5.8). Lifecycle: draft →
 * pending_approval (only at/above the
 * approval threshold) → approved →
 * in_transit (only with the in-transit
 * leg) → completed; reversed is terminal.
 * The money moves as paired movements
 * (F5.7) + balanced journals (F4.8) at
 * dispatch and at receipt confirmation.
 *
 * @property int $id
 * @property int $business_id
 * @property int $from_account_id
 * @property int $to_account_id
 * @property string $transfer_number
 * @property string $amount
 * @property string $fee_amount
 * @property string $currency
 * @property bool $in_transit
 * @property string $status
 * @property Carbon|null $transfer_date
 * @property string|null $reversal_reason
 * @property string|null $notes
 * @property int|null $branch_id
 */
#[Fillable(['business_id', 'branch_id', 'from_account_id', 'to_account_id', 'transfer_number', 'amount', 'fee_amount', 'currency', 'in_transit', 'status', 'dispatched_at', 'received_at', 'created_by', 'approved_by', 'dispatched_by', 'received_by', 'reversed_by_id', 'notes', 'transfer_date', 'reversal_reason', 'approved_at'])]
final class InternalTransfer extends Model
{
    use BelongsToBusiness;
    use SerializesBusinessTime;
    use HasDocumentAttribution;

    /** @use HasFactory<InternalTransferFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REVERSED = 'reversed';

    /** @var array<string, string> */
    protected $casts = [
        'approved_at' => 'datetime',
        'amount' => 'decimal:4',
        'fee_amount' => 'decimal:4',
        'in_transit' => 'boolean',
        'dispatched_at' => 'datetime',
        'transfer_date' => 'date',
        'received_at' => 'datetime',
    ];

    protected static function newFactory(): InternalTransferFactory
    {
        return InternalTransferFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'from_account_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'to_account_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /**
     * Money confirmer / approver — the existing approved_by column (Phase 20, F20.2).
     *
     * @return BelongsTo<User, $this>
     */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
