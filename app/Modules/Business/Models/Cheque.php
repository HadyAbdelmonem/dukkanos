<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A cheque (F9.5, E9.8): a customer cheque received or a
 * supplier cheque issued. One row is one cheque: receiving
 * posts at once (Dr cheques under collection 1430 / Cr
 * receivables) and issuing posts at once (Dr payables / Cr
 * cheques payable 2300), so a cheque never exists without its
 * posting. Every status transition posts its own journal (or
 * none, for the deposit — the money has not moved) in the same
 * transaction as the status change. A received cheque settles
 * the customer's invoice at receipt, like a receipt; a bounce
 * reverses the allocations and restores the receivable.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property string $direction
 * @property int|null $customer_id
 * @property int|null $supplier_id
 * @property int|null $endorsed_to_supplier_id
 * @property int|null $deposit_account_id
 * @property int|null $issued_from_account_id
 * @property string $bank_name
 * @property string $cheque_number
 * @property string $document_number
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property Carbon|null $received_at
 * @property Carbon|null $issued_at
 * @property Carbon $due_date
 * @property Carbon|null $deposited_at
 * @property Carbon|null $collected_at
 * @property Carbon|null $cleared_at
 * @property Carbon|null $bounced_at
 * @property Carbon|null $returned_at
 * @property Carbon|null $endorsed_at
 * @property Carbon|null $cancelled_at
 * @property string $bounce_fee_amount
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $receipt_journal_entry_id
 * @property int|null $settlement_journal_entry_id
 * @property int|null $fee_journal_entry_id
 */
#[Fillable(['business_id', 'branch_id', 'direction', 'customer_id', 'supplier_id', 'endorsed_to_supplier_id', 'deposit_account_id', 'issued_from_account_id', 'bank_name', 'cheque_number', 'document_number', 'amount', 'currency', 'status', 'received_at', 'issued_at', 'due_date', 'deposited_at', 'collected_at', 'cleared_at', 'bounced_at', 'returned_at', 'endorsed_at', 'cancelled_at', 'bounce_fee_amount', 'notes', 'created_by', 'receipt_journal_entry_id', 'settlement_journal_entry_id', 'fee_journal_entry_id'])]
final class Cheque extends Model
{
    use BelongsToBusiness;

    public const DIRECTION_RECEIVED = 'received';

    public const DIRECTION_ISSUED = 'issued';

    public const DIRECTIONS = [
        self::DIRECTION_RECEIVED,
        self::DIRECTION_ISSUED,
    ];

    public const STATUS_IN_HAND = 'in_hand';

    public const STATUS_DEPOSITED = 'deposited';

    public const STATUS_COLLECTED = 'collected';

    public const STATUS_BOUNCED = 'bounced';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_ENDORSED = 'endorsed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_CLEARED = 'cleared';

    /** Terminal statuses: no further transition is legal. */
    public const TERMINAL_STATUSES = [
        self::STATUS_COLLECTED,
        self::STATUS_BOUNCED,
        self::STATUS_RETURNED,
        self::STATUS_ENDORSED,
        self::STATUS_CANCELLED,
        self::STATUS_CLEARED,
    ];

    /** Numbering prefix per direction (CHR-, CHI-). */
    public const NUMBER_PREFIXES = [
        self::DIRECTION_RECEIVED => 'CHR-',
        self::DIRECTION_ISSUED => 'CHI-',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'date',
            'issued_at' => 'date',
            'due_date' => 'date',
            'deposited_at' => 'datetime',
            'collected_at' => 'datetime',
            'cleared_at' => 'datetime',
            'bounced_at' => 'datetime',
            'returned_at' => 'datetime',
            'endorsed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'amount' => 'decimal:4',
            'bounce_fee_amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function endorsedSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'endorsed_to_supplier_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function depositAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'deposit_account_id');
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function issuedFromAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'issued_from_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function receiptJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'receipt_journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function settlementJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'settlement_journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function feeJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'fee_journal_entry_id');
    }

    /** @return HasMany<ChequeAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(ChequeAllocation::class);
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isReceived(): bool
    {
        return $this->direction === self::DIRECTION_RECEIVED;
    }

    public function isIssued(): bool
    {
        return $this->direction === self::DIRECTION_ISSUED;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}
