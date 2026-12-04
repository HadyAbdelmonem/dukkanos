<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use Database\Factories\FixedAssetDepreciationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One posted depreciation slice (F11.5): an asset, a `YYYY-MM`
 * period, an amount, and the journal that posted it. Unique per
 * (asset, period) — a month is never depreciated twice.
 *
 * @property int $id
 * @property int $fixed_asset_id
 * @property string $period
 * @property string $amount
 * @property int|null $journal_entry_id
 */
final class FixedAssetDepreciation extends Model
{
    /** @use HasFactory<FixedAssetDepreciationFactory> */
    use HasFactory;

    protected $fillable = [
        'fixed_asset_id',
        'period',
        'amount',
        'journal_entry_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'amount' => 'decimal:4',
    ];

    protected static function newFactory(): FixedAssetDepreciationFactory
    {
        return FixedAssetDepreciationFactory::new();
    }

    /** @return BelongsTo<FixedAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
