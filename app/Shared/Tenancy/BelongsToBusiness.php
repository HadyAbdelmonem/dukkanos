<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

/**
 * Marks a model as tenant-owned (F2.5, ADR-002 decision 1): it
 * carries a `business_id` column and all of its queries are
 * narrowed to the resolved tenant by the TenantScope global
 * scope.
 *
 * Child tables without their own `business_id` (BranchSettings,
 * MemberRole, RolePermission) do NOT use this trait — they are
 * scoped through their parent plus policies. No code may query a
 * child table directly without going through its parent; if a
 * later phase needs a direct query path, that phase
 * denormalises `business_id` onto the child first.
 */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope(new TenantScope);
    }
}
