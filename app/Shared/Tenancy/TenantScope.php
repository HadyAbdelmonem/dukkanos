<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope restricting tenant-owned models to the current
 * business (F2.5, ADR-002 decision 3).
 *
 * When a TenantContext is resolved (an HTTP request the
 * ResolveTenantContext middleware has authorised), every query on
 * a scoped model is narrowed to that business. When there is no
 * context (console, seeders, tests calling models directly), the
 * scope adds nothing — queries run unscoped, exactly as before
 * F2.5.
 *
 * Cross-business reads must bypass this explicitly with
 * `withoutGlobalScope(TenantScope::class)` and say why
 * (e.g. PermissionService::isOwnerAnywhere). A silent bypass is a
 * defect, not a convenience.
 *
 * @implements Scope<Model>
 */
final class TenantScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $business = app(TenantContext::class)->business();

        if ($business === null) {
            return;
        }

        $builder->where($model->qualifyColumn('business_id'), $business->getKey());
    }
}
