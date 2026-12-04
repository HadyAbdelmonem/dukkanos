<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Modules\Business\Models\Business;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\FixedAssetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One fixed asset (F11.5): its category (which fixes its GL
 * account), acquisition cost, salvage value and useful life in
 * months. Depreciation is straight-line, monthly, starting the
 * month AFTER acquisition; the last month takes the rounding
 * remainder. Book value is computed, never stored.
 *
 * @property int $id
 * @property int $business_id
 * @property string $name
 * @property string $category
 * @property int $asset_account_id
 * @property Carbon $acquisition_date
 * @property string $cost
 * @property string $salvage_value
 * @property int $useful_life_months
 * @property string $status
 * @property int|null $acquisition_journal_entry_id
 * @property Carbon|null $disposed_at
 * @property string|null $disposal_sale_amount
 * @property int|null $disposal_journal_entry_id
 * @property string|null $notes
 * @property int|null $created_by
 */
final class FixedAsset extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<FixedAssetFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISPOSED = 'disposed';

    public const STATUS_FULLY_DEPRECIATED = 'fully_depreciated';

    public const CATEGORY_VEHICLES = 'vehicles';

    public const CATEGORY_EQUIPMENT = 'equipment';

    public const CATEGORY_FURNITURE = 'furniture';

    public const CATEGORY_COMPUTERS = 'computers';

    /** @var list<string> */
    public const CATEGORIES = [
        self::CATEGORY_VEHICLES,
        self::CATEGORY_EQUIPMENT,
        self::CATEGORY_FURNITURE,
        self::CATEGORY_COMPUTERS,
    ];

    protected $fillable = [
        'business_id',
        'name',
        'category',
        'asset_account_id',
        'acquisition_date',
        'cost',
        'salvage_value',
        'useful_life_months',
        'status',
        'acquisition_journal_entry_id',
        'disposed_at',
        'disposal_sale_amount',
        'disposal_journal_entry_id',
        'notes',
        'created_by',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'acquisition_date' => 'date',
        'cost' => 'decimal:4',
        'salvage_value' => 'decimal:4',
        'disposed_at' => 'date',
        'disposal_sale_amount' => 'decimal:4',
    ];

    protected static function newFactory(): FixedAssetFactory
    {
        return FixedAssetFactory::new();
    }

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'asset_account_id');
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<FixedAssetDepreciation, $this> */
    public function depreciations(): HasMany
    {
        return $this->hasMany(FixedAssetDepreciation::class, 'fixed_asset_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function acquisitionJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'acquisition_journal_entry_id');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function disposalJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'disposal_journal_entry_id');
    }
}
