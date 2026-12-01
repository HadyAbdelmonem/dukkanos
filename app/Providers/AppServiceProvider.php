<?php

namespace App\Providers;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Policies\BranchPolicy;
use App\Modules\Business\Policies\BusinessPolicy;
use App\Modules\Business\Policies\BusinessSettingsPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Business policies (F2.3). Module models are not auto-discovered
        // by Laravel's policy guesser, so they are registered explicitly.
        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(BusinessSettings::class, BusinessSettingsPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
    }
}
