<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Database\Factories\BankStatementMatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One MANUAL match of a statement line to a ledger movement
 * (F11.4, D3): the user picks the movement; there is no
 * auto-match code path anywhere, and amount alone never
 * confirms a match.
 *
 * @property int $id
 * @property int $bank_statement_item_id
 * @property int $cash_account_movement_id
 * @property int|null $matched_by
 * @property string $matched_at
 */
final class BankStatementMatch extends Model
{
    /** @use HasFactory<BankStatementMatchFactory> */
    use HasFactory;

    protected $fillable = [
        'bank_statement_item_id',
        'cash_account_movement_id',
        'matched_by',
        'matched_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'matched_at' => 'datetime',
    ];

    protected static function newFactory(): BankStatementMatchFactory
    {
        return BankStatementMatchFactory::new();
    }

    /** @return BelongsTo<BankStatementItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BankStatementItem::class, 'bank_statement_item_id');
    }

    /** @return BelongsTo<CashAccountMovement, $this> */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashAccountMovement::class, 'cash_account_movement_id');
    }
}
