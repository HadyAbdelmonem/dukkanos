<?php

namespace App\Models;

use App\Modules\Identity\Models\User;
use App\Shared\Tenancy\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Immutable audit-log entry (F1.5). Audit rows are never updated or
 * deleted by the application — there is no `updated_at` column.
 * `business_id` is nullable for system/auth events; inside a
 * resolved tenant request the TenantScope (F2.5) narrows audit
 * reads to that business.
 */
class AuditLog extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id',
        'user_id',
        'auditable_type',
        'auditable_id',
        'action',
        'changes',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'user_id' => 'integer',
        'changes' => 'array',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
