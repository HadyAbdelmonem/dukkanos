<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Database\Factories\BankStatementItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One line of a bank/wallet statement (F11.4). The amount is
 * SIGNED (+ in, − out) exactly as the bank states it.
 *
 * @property int $id
 * @property int $bank_statement_id
 * @property Carbon $occurred_on
 * @property string|null $reference
 * @property string|null $description
 * @property string $amount
 */
final class BankStatementItem extends Model
{
    /** @use HasFactory<BankStatementItemFactory> */
    use HasFactory;

    protected $fillable = [
        'bank_statement_id',
        'occurred_on',
        'reference',
        'description',
        'amount',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'occurred_on' => 'date',
        'amount' => 'decimal:4',
    ];

    protected static function newFactory(): BankStatementItemFactory
    {
        return BankStatementItemFactory::new();
    }

    /** @return BelongsTo<BankStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    /** @return HasOne<BankStatementMatch, $this> */
    public function match(): HasOne
    {
        return $this->hasOne(BankStatementMatch::class, 'bank_statement_item_id');
    }
}
