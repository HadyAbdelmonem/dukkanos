<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Idempotency ledger for create-shop (Phase 17, F17.4).
 *
 * One row per idempotency key, written inside the provisioning
 * transaction: a double submit or a retried request finds this
 * row and returns the already-created shop instead of creating
 * a second one; the same key with a different payload hash is a
 * 409. `payload_hash` is an HMAC — the payload itself (and any
 * password in it) is never stored.
 *
 * @property int $id
 * @property string $idempotency_key
 * @property int $actor_id
 * @property string $payload_hash
 * @property int|null $business_id
 * @property int|null $owner_user_id
 */
#[Fillable(['idempotency_key', 'actor_id', 'payload_hash', 'business_id', 'owner_user_id'])]
final class PlatformProvisioningRequest extends Model
{
    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}
