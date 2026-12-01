<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Policies\ApprovalRulePolicy;
use App\Modules\Business\Policies\AttachmentPolicy;
use App\Modules\Business\Policies\AuditLogPolicy;
use App\Modules\Business\Policies\BranchPolicy;
use App\Modules\Business\Policies\BusinessMemberPolicy;
use App\Modules\Business\Policies\BusinessPolicy;
use App\Modules\Business\Policies\BusinessSettingsPolicy;
use App\Modules\Business\Policies\CashAccountPolicy;
use App\Modules\Business\Policies\RolePolicy;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Tenant context (F2.5, ADR-002): one resolved business per
        // request, shared by the middleware, the global scope, and
        // any service that needs it.
        $this->app->singleton(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Business policies (F2.3, F2.4). Module models are not
        // auto-discovered by Laravel's policy guesser, so they are
        // registered explicitly.
        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(BusinessSettings::class, BusinessSettingsPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(BusinessMember::class, BusinessMemberPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(CashAccount::class, CashAccountPolicy::class);
        Gate::policy(ApprovalRule::class, ApprovalRulePolicy::class);
    }
}
