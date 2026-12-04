<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * One custody settlement receipt (F9.7, E9.11). The row IS the
 * posting: the journal (Dr the receipt's expense category / Cr
 * custody 1421) lands in the same transaction as the row, so a
 * receipt can never be settled twice. The receipt's photo
 * attaches to this row via AttachmentService.
 *
 * @property int $id
 * @property int $business_id
 * @property int $custody_id
 * @property int $gl_account_id
 * @property string $amount
 * @property string $description
 * @property string|null $receipt_number
 * @property Carbon $settled_at
 * @property int|null $created_by
 * @property int|null $journal_entry_id
 */
#[Fillable(['business_id', 'custody_id', 'gl_account_id', 'amount', 'description', 'receipt_number', 'settled_at', 'created_by', 'journal_entry_id'])]
final class EmployeeCustodySettlement extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'settled_at' => 'date',
        ];
    }

    /** @return BelongsTo<EmployeeCustody, $this> */
    public function custody(): BelongsTo
    {
        return $this->belongsTo(EmployeeCustody::class, 'custody_id');
    }

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return MorphMany<Attachment, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
