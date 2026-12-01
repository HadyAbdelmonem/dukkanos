<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Immutable audit-log entry (F1.5). Audit rows are never updated or
 * deleted by the application — there is no `updated_at` column.
 * `business_id` is nullable until Phase 2 wires tenant context.
 */
class AuditLog extends Model
{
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

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
