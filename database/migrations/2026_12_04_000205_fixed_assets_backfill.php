<?php

use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F11.5 fixed-asset permissions + the 7 new chart
// accounts (1600 group, 1610–1640 leaves, 1690 accumulated
// depreciation, 5310 depreciation expense, 5320 disposal loss)
// for businesses created before this migration. The permission
// part is self-contained (names/scopes/template grants hardcoded,
// the F10.2 pattern); the chart part runs the two idempotent
// seeders per business (the 000198 pattern — they create only
// the rows missing by code / by role).
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $grants = [
            'fixed_assets.view' => ['owner', 'manager', 'accountant'],
            'fixed_assets.manage' => ['owner', 'manager', 'accountant'],
        ];

        foreach ($grants as $name => $templates) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => 'tenant', 'description' => null, 'created_at' => $now, 'updated_at' => $now],
            );
            $permissionId = (int) DB::table('permissions')->where('name', $name)->value('id');

            $roles = DB::table('roles')->select('id', 'template')->get();
            foreach ($roles as $role) {
                if (! in_array($role->template, $templates, true)) {
                    continue;
                }

                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }

        foreach (Business::query()->orderBy('id')->get() as $business) {
            app(SeedDefaultChartOfAccountsAction::class)($business, null);
            app(SeedDefaultAccountMappingsAction::class)($business, null);
        }
    }

    public function down(): void
    {
        $names = ['fixed_assets.view', 'fixed_assets.manage'];

        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        DB::table('account_mappings')->whereIn('system_role', ['accumulated_depreciation', 'depreciation_expense', 'disposal_loss'])->delete();
        DB::table('chart_of_accounts')->whereIn('code', ['1600', '1610', '1620', '1630', '1640', '1690', '5310', '5320'])->delete();
    }
};
