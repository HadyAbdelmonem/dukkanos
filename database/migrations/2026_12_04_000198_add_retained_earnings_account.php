<?php

use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F11.2 retained-earnings account (3400) for
// businesses created before this migration: the two seeders
// are idempotent (they create only the rows missing by code /
// by role), so re-running the migration creates no duplicates.
// The actor is null — the seed audit rows record a system
// backfill, not a user act.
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
        // The journal-lines FK restricts the rollback while a
        // year-end closing journal references 3400 — that is the
        // safe failure, not silent data loss.
        DB::table('account_mappings')->where('system_role', 'retained_earnings')->delete();
        DB::table('chart_of_accounts')->where('code', '3400')->delete();
    }
};
