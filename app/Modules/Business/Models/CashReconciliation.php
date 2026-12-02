<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\CashReconciliationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cash-account reconciliation (F5.9,
 * E5.17): the expected closing is the
 * ledger balance at creation, the counted
 * closing is entered by the user, and the
 * variance is counted − expected. Approving
 * a non-zero variance posts the adjustment
 * (a movement + a journal); a zero variance
 * completes with no movement and no journal.
 *
 * @property int $id
 * @property int $business_id
 * @property int $cash_account_id
 * @property string $expected_closing
 * @property string $counted_closing
 * @property string $variance
 * @property string $status
 */
#[Fillable(['business_id', 'cash_account_id', 'reconciliation_date', 'expected_closing', 'counted_closing', 'variance', 'status', 'counted_by', 'approved_by', 'notes'])]
final class CashReconciliation extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<CashReconciliationFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_COMPLETED = 'completed';

    /** @var array<string, string> */
    protected $casts = [
        'reconciliation_date' => 'date',
        'expected_closing' => 'decimal:4',
        'counted_closing' => 'decimal:4',
        'variance' => 'decimal:4',
    ];

    protected static function newFactory(): CashReconciliationFactory
    {
        return CashReconciliationFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return HasMany<ReconciliationMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(ReconciliationMatch::class, 'cash_reconciliation_id');
    }
}
