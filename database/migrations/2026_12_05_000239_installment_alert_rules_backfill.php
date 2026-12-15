<?php

use App\Modules\Business\Actions\SeedDefaultAlertRulesAction;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F15.1 installment alert rules for businesses
// created before this migration. SeedDefaultAlertRulesAction
// is idempotent (firstOrCreate), so businesses that already
// have the rules keep their thresholds.
return new class extends Migration
{
    public function up(): void
    {
        foreach (Business::query()->orderBy('id')->get() as $business) {
            app(SeedDefaultAlertRulesAction::class)($business);
        }
    }

    public function down(): void
    {
        DB::table('alert_rules')->whereIn('key', ['installment_due', 'installment_overdue'])->delete();
        DB::table('alerts')->whereIn('rule_key', ['installment_due', 'installment_overdue'])->delete();
    }
};
