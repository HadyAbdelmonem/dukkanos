<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// F9.3: the `expense_payables` account (2120) and the nine
// default expense-category accounts (5210–5290) for businesses
// created before this migration. The chart seeder fills only
// rows missing by code and the mappings seeder only roles
// missing by key, so this mirrors both seeders for the new role
// and the new accounts. New businesses get them from the
// seeders directly (DefaultChartOfAccounts + SystemAccountRole).
return new class extends Migration
{
    /** @var array<int, array{code: string, parent: string, name_ar: string, name_en: string, account_type: string, normal_balance: string}> */
    private array $accounts = [
        ['code' => '2120', 'parent' => '2100', 'name_ar' => 'مصروفات مستحقة', 'name_en' => 'Accrued expenses', 'account_type' => 'liability', 'normal_balance' => 'credit'],
        ['code' => '5210', 'parent' => '5200', 'name_ar' => 'إيجار', 'name_en' => 'Rent', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5220', 'parent' => '5200', 'name_ar' => 'كهرباء ومياه ومرافق', 'name_en' => 'Utilities', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5230', 'parent' => '5200', 'name_ar' => 'رواتب وأجور', 'name_en' => 'Salaries & wages', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5240', 'parent' => '5200', 'name_ar' => 'نقل ومواصلات', 'name_en' => 'Transport & fuel', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5250', 'parent' => '5200', 'name_ar' => 'مستلزمات وقرطاسية', 'name_en' => 'Supplies & stationery', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5260', 'parent' => '5200', 'name_ar' => 'صيانة وإصلاح', 'name_en' => 'Maintenance & repairs', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5270', 'parent' => '5200', 'name_ar' => 'تسويق وإعلان', 'name_en' => 'Marketing & advertising', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5280', 'parent' => '5200', 'name_ar' => 'اتصالات وإنترنت', 'name_en' => 'Communications & internet', 'account_type' => 'expense', 'normal_balance' => 'debit'],
        ['code' => '5290', 'parent' => '5200', 'name_ar' => 'مصروفات أخرى', 'name_en' => 'Other expenses', 'account_type' => 'expense', 'normal_balance' => 'debit'],
    ];

    public function up(): void
    {
        $now = now();

        $businesses = DB::table('businesses')->select('id')->get();

        foreach ($businesses as $business) {
            $businessId = (int) $business->id;

            $payableId = null;

            foreach ($this->accounts as $row) {
                $existing = DB::table('chart_of_accounts')
                    ->where('business_id', $businessId)
                    ->where('code', $row['code'])
                    ->first();

                if ($existing === null) {
                    $parentId = DB::table('chart_of_accounts')
                        ->where('business_id', $businessId)
                        ->where('code', $row['parent'])
                        ->value('id');

                    $accountId = DB::table('chart_of_accounts')->insertGetId([
                        'business_id' => $businessId,
                        'parent_id' => $parentId,
                        'code' => $row['code'],
                        'name_ar' => $row['name_ar'],
                        'name_en' => $row['name_en'],
                        'account_type' => $row['account_type'],
                        'normal_balance' => $row['normal_balance'],
                        'is_system' => true,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $accountId = (int) $existing->id;
                }

                if ($row['code'] === '2120') {
                    $payableId = $accountId;
                }
            }

            DB::table('account_mappings')->updateOrInsert(
                ['business_id' => $businessId, 'system_role' => 'expense_payables'],
                ['gl_account_id' => $payableId, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        $codes = array_column($this->accounts, 'code');

        $accountIds = DB::table('chart_of_accounts')->whereIn('code', $codes)->pluck('id');

        DB::table('account_mappings')->where('system_role', 'expense_payables')->delete();
        DB::table('chart_of_accounts')->whereIn('id', $accountIds)->delete();
    }
};
