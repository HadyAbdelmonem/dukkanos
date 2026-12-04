<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\User;
use Database\Factories\QuotationRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One preserved version of a quotation
 * (F8.7). Every edit of a SENT quotation
 * snapshots the state it replaces here
 * (version, lines + totals + validity +
 * notes) before the edit lands. A revision
 * is a record, never re-priced.
 *
 * @property int $id
 * @property int $quotation_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property int|null $created_by
 */
#[Fillable(['quotation_id', 'version', 'snapshot', 'created_by'])]
final class QuotationRevision extends Model
{
    /** @use HasFactory<QuotationRevisionFactory> */
    use HasFactory;

    protected static function newFactory(): QuotationRevisionFactory
    {
        return QuotationRevisionFactory::new();
    }

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
