<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A per-user, per-rule subscription (F10.5): the opt-out.
 * Default is subscribed (enabled = true). A MISSING row is
 * treated as subscribed by the evaluator, so members who
 * joined before subscriptions existed still receive alerts.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $rule_key
 * @property bool $enabled
 */
#[Fillable(['business_id', 'user_id', 'rule_key', 'enabled'])]
final class AlertSubscription extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
