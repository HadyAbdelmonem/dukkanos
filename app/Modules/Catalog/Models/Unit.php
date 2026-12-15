<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Business\Models\Business;
use App\Shared\Tenancy\BelongsToBusiness;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A unit of measure (F3.2). `precision` is the maximum number of
 * decimals a user may enter for a quantity in this unit (0–3, never
 * above the Quantity storage scale). Units are deleted only when
 * no product uses them (enforced by `DeleteUnitAction`).
 *
 * @property int $id
 * @property int $business_id
 * @property string $name_ar
 * @property string|null $name_en
 * @property string $symbol
 * @property int $precision
 */
#[Fillable(['business_id', 'name_ar', 'name_en', 'symbol', 'precision'])]
final class Unit extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    protected static function newFactory(): UnitFactory
    {
        return UnitFactory::new();
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<ProductUnit, $this> */
    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    /** @param  Builder<Unit>  $query */
    public function scopeOrdered($query): void
    {
        $query->orderBy('name_ar');
    }
}
