<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Models\DocumentSequence;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A branch of a business (F2.3). Bilingual names per the ERD. Branches
 * are archived via `status`, never hard-deleted. A business always
 * keeps at least one active branch (enforced by
 * `ArchiveBranchAction`).
 *
 * @property int $id
 * @property int $business_id
 * @property string $name_ar
 * @property string $name_en
 * @property string $status
 */
#[Fillable(['business_id', 'name_ar', 'name_en', 'status'])]
final class Branch extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    /**
     * The factory for this model. Set explicitly because the model lives
     * in the Business module (see Business::newFactory()).
     */
    protected static function newFactory(): BranchFactory
    {
        return BranchFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<BranchSettings, $this> */
    public function settings(): HasMany
    {
        return $this->hasMany(BranchSettings::class);
    }

    /** @return HasMany<DocumentSequence, $this> */
    public function sequences(): HasMany
    {
        return $this->hasMany(DocumentSequence::class);
    }

    /** @param  Builder<Branch>  $query */
    public function scopeActive($query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    /**
     * The branch's timezone: its own `timezone` setting when set,
     * otherwise the business timezone.
     */
    public function effectiveTimezone(): string
    {
        $override = $this->settings()
            ->where('setting_key', 'timezone')
            ->value('setting_value');

        if (is_string($override) && $override !== '') {
            return $override;
        }

        return $this->business->timezone;
    }
}
