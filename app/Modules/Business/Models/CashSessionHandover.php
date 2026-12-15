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
 * A drawer handover (F9.2) — the outgoing holder counts and
 * submits, the incoming holder counts and confirms. Rows are
 * never edited or deleted: the full history stays visible even
 * after the session locks.
 *
 * @property int $id
 * @property int $business_id
 * @property int $cash_session_id
 * @property int|null $outgoing_user_id
 * @property int|null $incoming_user_id
 * @property string $outgoing_count
 * @property string|null $incoming_count
 * @property Carbon $submitted_at
 * @property Carbon|null $confirmed_at
 * @property string $status
 */
#[Fillable(['business_id', 'cash_session_id', 'outgoing_user_id', 'incoming_user_id', 'outgoing_count', 'incoming_count', 'submitted_at', 'confirmed_at', 'status'])]
final class CashSessionHandover extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'outgoing_count' => 'decimal:4',
            'incoming_count' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<CashSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function outgoingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'outgoing_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function incomingUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'incoming_user_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
