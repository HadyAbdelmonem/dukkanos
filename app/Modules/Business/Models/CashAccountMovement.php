<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\Attribution\HasDocumentAttribution;
use App\Shared\Tenancy\BelongsToBusiness;
use Brick\Math\BigDecimal;
use Database\Factories\CashAccountMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One money event on one cash account (F5.7).
 * Append-only: rows are never edited or
 * deleted — a reversal writes a new row and
 * marks the original reversed. The balance
 * is opening + posted inflows − posted
 * outflows, deterministic by posting
 * sequence (id).
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $branch_id
 * @property int $cash_account_id
 * @property string $movement_number
 * @property string $direction
 * @property string $signed_amount
 * @property string $currency
 * @property string $movement_type
 * @property string $source_type
 * @property string $source_id
 * @property string|null $source_number
 * @property int|null $counterparty_id
 * @property string|null $counterparty_type
 * @property int|null $payment_method_id
 * @property string|null $external_reference
 * @property string $posting_status
 * @property int|null $reversal_id
 * @property Carbon $transaction_at
 * @property int|null $created_by
 * @property int|null $posted_by
 * @property Carbon|null $posted_at
 * @property Carbon|null $posted_by_backfilled_at
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 */
#[Fillable(['business_id', 'branch_id', 'cash_account_id', 'movement_number', 'direction', 'signed_amount', 'currency', 'movement_type', 'source_type', 'source_id', 'source_number', 'counterparty_id', 'counterparty_type', 'payment_method_id', 'external_reference', 'transaction_at', 'recorded_at', 'posting_status', 'reversal_id', 'created_by', 'approved_by', 'notes', 'posted_at', 'approved_at'])]
final class CashAccountMovement extends Model
{
    use HasDocumentAttribution;

    /** Phase 20 (F20.1): entering one of these statuses stamps posted_by server-side. */
    public const ATTRIBUTION_POSTED_STATUSES = [self::STATUS_POSTED];

    /** Phase 20 (F20.2): money confirmed at recording; confirmer reuses approved_by. */
    public const ATTRIBUTION_CONFIRM_ON_CREATE = true;

    public const ATTRIBUTION_STATUS_COLUMN = 'posting_status';

    use BelongsToBusiness;

    /** @use HasFactory<CashAccountMovementFactory> */
    use HasFactory;

    public const DIRECTION_IN = 'in';

    public const DIRECTION_OUT = 'out';

    public const STATUS_POSTED = 'posted';

    public const STATUS_REVERSED = 'reversed';

    public const TYPES = [
        'opening_balance',
        'sale_receipt',
        'customer_collection',
        'customer_advance',
        'supplier_payment',
        'purchase_payment',
        'supplier_advance',
        'expense_payout',
        'other_income',
        'owner_drawing',
        'capital_injection',
        'customer_refund',
        'supplier_refund',
        'cash_deposit',
        'cash_withdrawal',
        'internal_transfer_in',
        'internal_transfer_out',
        'cheque_collection',
        'cheque_return',
        'cheque_payment',
        'card_settlement',
        'wallet_settlement',
        'bank_fee',
        'employee_custody_issue',
        'employee_custody_settlement',
        'employee_custody_return',
        'employee_advance_issue',
        'employee_advance_repayment',
        'approved_adjustment',
        'transfer_fee',
        'asset_purchase',
        'asset_disposal',
        'withholding_remittance',
        'stamp_duty_remittance',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'approved_at' => 'datetime',
        'posted_by_backfilled_at' => 'datetime',
        'posted_at' => 'datetime',
        'signed_amount' => 'decimal:4',
        'transaction_at' => 'datetime',
        'recorded_at' => 'datetime',
    ];

    protected static function newFactory(): CashAccountMovementFactory
    {
        return CashAccountMovementFactory::new();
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

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return HasOne<BankStatementMatch, $this> */
    public function bankStatementMatch(): HasOne
    {
        return $this->hasOne(BankStatementMatch::class, 'cash_account_movement_id');
    }

    /**
     * The balance of an account: opening + inflows − outflows. Both
     * posted and reversed movements count: a reversal movement is
     * real money, and the original's `reversed` status marks it as
     * undone BY that movement — excluding the original would
     * double-count the reversal. Draft/pending/voided movements
     * (which arrive with later workflows) never count.
     */
    public static function balanceFor(CashAccount $account): string
    {
        $posted = (string) self::query()
            ->where('cash_account_id', $account->getKey())
            ->whereIn('posting_status', [self::STATUS_POSTED, self::STATUS_REVERSED])
            ->sum('signed_amount');

        return (string) BigDecimal::of($account->opening_balance)->plus(BigDecimal::of($posted))->toScale(4);
    }

    /**
     * Who made the document effective (Phase 20, F20.1).
     *
     * @return BelongsTo<User, $this>
     */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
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
