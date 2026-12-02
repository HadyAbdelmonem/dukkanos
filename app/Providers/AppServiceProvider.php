<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Policies\ChartOfAccountPolicy;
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
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Policies\BrandPolicy;
use App\Modules\Catalog\Policies\CableRollPolicy;
use App\Modules\Catalog\Policies\CategoryPolicy;
use App\Modules\Catalog\Policies\PriceHistoryPolicy;
use App\Modules\Catalog\Policies\PriceListPolicy;
use App\Modules\Catalog\Policies\ProductPolicy;
use App\Modules\Catalog\Policies\ProductPricePolicy;
use App\Modules\Catalog\Policies\TaxRatePolicy;
use App\Modules\Catalog\Policies\UnitPolicy;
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
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Brand::class, BrandPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(TaxRate::class, TaxRatePolicy::class);
        Gate::policy(CableRoll::class, CableRollPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(PriceList::class, PriceListPolicy::class);
        Gate::policy(ProductPrice::class, ProductPricePolicy::class);
        Gate::policy(PriceHistory::class, PriceHistoryPolicy::class);
        Gate::policy(ChartOfAccount::class, ChartOfAccountPolicy::class);
    }
}
