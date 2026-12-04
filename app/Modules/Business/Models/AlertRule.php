<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One alert rule for one business (F10.5, E10.6): the
 * per-business override of an AlertRuleRegistry definition.
 * `thresholds` holds the rule's numbers (days / amount /
 * percent); rules whose condition IS the threshold store an
 * empty object. Disabling a rule stops future firing; it
 * does not resolve the rule's open alerts.
 *
 * @property int $id
 * @property int $business_id
 * @property string $key
 * @property bool $enabled
 * @property array<string, int> $thresholds
 */
#[Fillable(['business_id', 'key', 'enabled', 'thresholds'])]
final class AlertRule extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'thresholds' => 'array',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return HasMany<Alert, $this> */
    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }
}
