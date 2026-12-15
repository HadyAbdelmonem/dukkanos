<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Database\Factories\ReconciliationMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One manual match of a ledger movement to
 * a statement line (F5.9, E5.17). Matching
 * is manual, one movement at a time, by
 * reference — amount alone never confirms
 * a match, and there is no auto-match code
 * path anywhere.
 *
 * @property int $id
 * @property int $cash_reconciliation_id
 * @property int $cash_account_movement_id
 * @property string $statement_reference
 */
#[Fillable(['cash_reconciliation_id', 'cash_account_movement_id', 'statement_reference', 'matched_by'])]
final class ReconciliationMatch extends Model
{
    /** @use HasFactory<ReconciliationMatchFactory> */
    use HasFactory;

    protected static function newFactory(): ReconciliationMatchFactory
    {
        return ReconciliationMatchFactory::new();
    }

    /** @return BelongsTo<CashReconciliation, $this> */
    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(CashReconciliation::class, 'cash_reconciliation_id');
    }

    /** @return BelongsTo<CashAccountMovement, $this> */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashAccountMovement::class, 'cash_account_movement_id');
    }
}
