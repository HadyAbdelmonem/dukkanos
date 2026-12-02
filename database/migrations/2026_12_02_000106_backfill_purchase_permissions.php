<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F7.1 `purchase.view` and
// `purchase.manage` permissions (see
// docs/phase7/01-f7.1-plan.md §0.10) for
// businesses created before this migration.
// Self-contained: the permission names and
// the template grants are hardcoded here,
// mirroring RoleTemplates::catalog() /
// templates() at the time of writing. The
// Owner template holds every key
// automatically and needs no row.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (['purchase.view', 'purchase.manage'] as $name) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => 'tenant', 'description' => null, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['purchase.view', 'purchase.manage'])
            ->pluck('id');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            if (! in_array($role->template, ['manager', 'accountant'], true)) {
                continue;
            }

            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')
            ->whereIn('name', ['purchase.view', 'purchase.manage'])
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
