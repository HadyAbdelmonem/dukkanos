<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An owner-digest recipient (F10.7): one row per
 * (business, user). Opt-in — a missing row means NO
 * digest. `time` is HH:MM in the business timezone;
 * `weekday` (0 = Sunday … 6 = Saturday) applies to
 * weekly rows only.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $frequency
 * @property int|null $weekday
 * @property string $time
 * @property bool $enabled
 */
#[Fillable(['business_id', 'user_id', 'frequency', 'weekday', 'time', 'enabled'])]
final class DigestRecipient extends Model
{
    use BelongsToBusiness;

    public const FREQUENCY_DAILY = 'daily';

    public const FREQUENCY_WEEKLY = 'weekly';

    /** @var list<string> */
    public const FREQUENCIES = [self::FREQUENCY_DAILY, self::FREQUENCY_WEEKLY];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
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
