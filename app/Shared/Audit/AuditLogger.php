<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\Models\AuditLog;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit-log helper (F1.5). One call records who did what to which record,
 * with the before/after values.
 *
 * - `$auditable` is any Eloquent model (morph), so the same helper serves
 *   invoices, products, users and settings.
 * - `$changes` is a plain array, typically `['field' => ['old' => …, 'new' => …]]`.
 *   Empty changes are stored as NULL.
 * - `$businessId` is nullable until Phase 2 wires tenant context; pass it
 *   whenever the caller knows it so call sites do not change later.
 * - The actor is recorded by id; IP and user agent come from the current
 *   request when one exists (null in console / queue jobs).
 * - Audit rows are immutable: there is no update path.
 */
final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $changes
     *
     * `$auditable` is nullable (F2.1): a security event is not always tied
     * to an existing record — a failed login for a nonexistent email has
     * no user to attach.
     */
    public static function record(
        string $action,
        ?Model $auditable = null,
        array $changes = [],
        ?User $actor = null,
        ?int $businessId = null,
    ): AuditLog {
        return AuditLog::create([
            'business_id' => $businessId,
            'user_id' => $actor?->getKey(),
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'action' => $action,
            'changes' => $changes === [] ? null : $changes,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
