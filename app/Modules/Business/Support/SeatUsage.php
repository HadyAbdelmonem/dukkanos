<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * How many of a plan's employee seats a shop is using (18 Dec 2026).
 *
 * A seat is a person who is not the owner: every membership that is
 * not declined and does not hold the Owner role, plus every invitation
 * still waiting for an answer. Counting pending invitations too is what
 * stops a shop from inviting ten people at once against a five-seat
 * plan.
 *
 * The owner never takes a seat, and a shop with no plan (or a plan with
 * a NULL employee limit) is never limited. Lowering a plan never
 * removes or blocks anyone already there: this is only ever asked
 * before a NEW invitation is created.
 */
final class SeatUsage
{
    /** Employees in use: memberships plus pending invitations, owner excluded. */
    public static function employeesInUse(Business $business, ?string $exceptEmail = null): int
    {
        $members = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->whereIn('status', [
                BusinessMember::STATUS_ACTIVE,
                BusinessMember::STATUS_INVITED,
                BusinessMember::STATUS_SUSPENDED,
            ])
            ->whereDoesntHave('memberRoles', fn ($query) => $query->whereHas(
                'role',
                fn ($role) => $role
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('template', RoleTemplates::TEMPLATE_OWNER),
            ))
            ->count();

        $pending = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->whereNull('replaced_at')
            ->when(
                $exceptEmail !== null,
                fn ($query) => $query->where('email', '!=', Str::lower(trim($exceptEmail))),
            )
            ->whereHas('role', fn ($query) => $query
                ->withoutGlobalScope(TenantScope::class)
                ->where('template', '!=', RoleTemplates::TEMPLATE_OWNER))
            ->count();

        return $members + $pending;
    }

    /** The plan's ceiling, or NULL when the shop is not limited. */
    public static function employeeLimit(Business $business): ?int
    {
        $plan = $business->plan;

        return $plan?->max_employees;
    }

    /**
     * Refuse one more employee when the plan is full. Called from the
     * invite path only — the message names the plan, its limit and how
     * to raise it.
     */
    public static function assertCanAddEmployee(Business $business, string $email): void
    {
        $plan = $business->plan;
        $limit = $plan?->max_employees;

        if ($plan === null || $limit === null) {
            return;
        }

        if (self::employeesInUse($business, $email) >= $limit) {
            throw ValidationException::withMessages([
                'email' => trans('plans.employee_limit_reached', [
                    'plan' => $plan->name,
                    'limit' => $limit,
                ]),
            ]);
        }
    }
}
