<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One user's read state for one alert (F10.5). A row is
 * created at alert creation time for every subscribed +
 * permitted member; `read_at` null means unread. The row
 * is the visibility grant: the center only ever lists
 * alerts the viewer has a recipient row for (and still
 * holds the rule's permission for).
 *
 * @property int $id
 * @property int $alert_id
 * @property int $user_id
 * @property Carbon|null $read_at
 */
#[Fillable(['alert_id', 'user_id', 'read_at'])]
final class AlertRecipient extends Model
{
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Alert, $this> */
    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
