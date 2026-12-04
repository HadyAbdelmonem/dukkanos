<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\BankStatementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * A bank/wallet statement as the bank states it (F11.4): the
 * period, the stated opening/closing balances, and its lines.
 * Import and matching post NOTHING — the tie-out is a report.
 *
 * @property int $id
 * @property int $business_id
 * @property int $cash_account_id
 * @property Carbon $period_from
 * @property Carbon $period_to
 * @property string $opening_balance
 * @property string $closing_balance
 * @property string $status
 * @property string|null $source_filename
 * @property int|null $imported_by
 */
final class BankStatement extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<BankStatementFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'business_id',
        'cash_account_id',
        'period_from',
        'period_to',
        'opening_balance',
        'closing_balance',
        'status',
        'source_filename',
        'imported_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'period_from' => 'date',
        'period_to' => 'date',
        'opening_balance' => 'decimal:4',
        'closing_balance' => 'decimal:4',
    ];

    protected static function newFactory(): BankStatementFactory
    {
        return BankStatementFactory::new();
    }

    /** @return BelongsTo<CashAccount, $this> */
    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class, 'cash_account_id');
    }

    /** @return HasMany<BankStatementItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(BankStatementItem::class, 'bank_statement_id');
    }

    /** @return HasManyThrough<BankStatementMatch, BankStatementItem, $this> */
    public function matches(): HasManyThrough
    {
        return $this->hasManyThrough(
            BankStatementMatch::class,
            BankStatementItem::class,
            'bank_statement_id',
            'bank_statement_item_id',
        );
    }

    /** @return HasMany<BankStatementItem, $this> */
    public function unmatchedItems(): HasMany
    {
        return $this->items()->whereDoesntHave('match');
    }
}
