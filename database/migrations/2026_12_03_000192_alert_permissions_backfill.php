<?php

use App\Modules\Business\Actions\SeedDefaultAlertRulesAction;
use App\Modules\Business\Models\Business;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F10.5 alert center for businesses created
// before this migration: the two permissions (self-contained,
// names/scopes/template grants hardcoded, mirroring
// RoleTemplates at the time of writing — the F10.2 pattern)
// plus the 15 default alert rules for every business via
// SeedDefaultAlertRulesAction. Subscriptions are not seeded:
// a missing subscription row means subscribed.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $grants = [
            'alerts.view' => ['owner', 'manager', 'accountant', 'cashier', 'warehouse'],
            'alerts.manage' => ['owner', 'manager'],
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
            app(SeedDefaultAlertRulesAction::class)($business);
        }
    }

    public function down(): void
    {
        $names = ['alerts.view', 'alerts.manage'];

        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        DB::table('alert_rules')->delete();
    }
};
