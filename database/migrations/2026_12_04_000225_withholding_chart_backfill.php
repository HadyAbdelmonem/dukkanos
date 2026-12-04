<?php

use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Migrations\Migration;

// Backfills the three F13.2 chart accounts
// (withholding_tax_receivable 1450, withholding_tax_payable 2420,
// income_tax_expense 5420) for businesses created before this
// migration. The seeders are idempotent (the 000198 pattern —
// they create only the rows missing by code / by role).
return new class extends Migration
{
    public function up(): void
    {
        foreach (Business::query()->orderBy('id')->get() as $business) {
            app(SeedDefaultChartOfAccountsAction::class)($business, null);
            app(SeedDefaultAccountMappingsAction::class)($business, null);
        }
    }

    public function down(): void
    {
        // The accounts are left in place (removing them would
        // orphan any journals that already reference them).
    }
};
