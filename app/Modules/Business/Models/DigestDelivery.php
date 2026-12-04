<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An owner-digest delivery (F10.7): the idempotency
 * record AND the history. One row per (business, user,
 * frequency, period_from). `payload` freezes the
 * numbers at send time; `whatsapp_text` freezes the
 * share-ready text.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $frequency
 * @property string $period_from
 * @property string $period_to
 * @property string $channel
 * @property string $status
 * @property Carbon|null $sent_at
 * @property string|null $error
 * @property string $subject
 * @property string $whatsapp_text
 * @property array<string, mixed> $payload
 */
#[Fillable([
    'business_id',
    'user_id',
    'frequency',
    'period_from',
    'period_to',
    'channel',
    'status',
    'sent_at',
    'error',
    'subject',
    'whatsapp_text',
    'payload',
])]
final class DigestDelivery extends Model
{
    use BelongsToBusiness;

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const CHANNEL_EMAIL = 'email';

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'datetime',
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
