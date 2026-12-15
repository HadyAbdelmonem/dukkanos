<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// F8.8: the `other_income` account (4500)
// for businesses created before this
// migration. The chart seeder fills only
// rows missing by code and the mappings
// seeder only roles missing by key, so this
// mirrors both seeders for the one new role.
// New businesses get it from the seeders
// directly (DefaultChartOfAccounts +
// SystemAccountRole).
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $businesses = DB::table('businesses')->select('id')->get();

        foreach ($businesses as $business) {
            $businessId = (int) $business->id;

            $existing = DB::table('chart_of_accounts')
                ->where('business_id', $businessId)
                ->where('code', '4500')
                ->first();

            if ($existing === null) {
                $parentId = DB::table('chart_of_accounts')
                    ->where('business_id', $businessId)
                    ->where('code', '4000')
                    ->value('id');

                $accountId = DB::table('chart_of_accounts')->insertGetId([
                    'business_id' => $businessId,
                    'parent_id' => $parentId,
                    'code' => '4500',
                    'name_ar' => 'إيرادات أخرى',
                    'name_en' => 'Other income',
                    'account_type' => 'revenue',
                    'normal_balance' => 'credit',
                    'is_system' => true,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $accountId = (int) $existing->id;
            }

            DB::table('account_mappings')->updateOrInsert(
                ['business_id' => $businessId, 'system_role' => 'other_income'],
                ['gl_account_id' => $accountId, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        $accountIds = DB::table('chart_of_accounts')->where('code', '4500')->pluck('id');

        DB::table('account_mappings')->where('system_role', 'other_income')->delete();
        DB::table('chart_of_accounts')->whereIn('id', $accountIds)->delete();
    }
};
