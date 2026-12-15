<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F6.1 `warehouse.view` and
// `warehouse.manage` permissions (see
// docs/phase6/01-f6.1-plan.md §0.3) for
// businesses created before this migration.
// Self-contained: the permission names and
// the template grants are hardcoded here,
// mirroring RoleTemplates::catalog() /
// templates() at the time of writing. The
// Owner gets all permissions automatically.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (['warehouse.view', 'warehouse.manage'] as $name) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => 'warehouse', 'description' => null, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['warehouse.view', 'warehouse.manage'])
            ->pluck('id', 'name');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            $grants = match ($role->template) {
                'manager', 'accountant' => ['warehouse.view', 'warehouse.manage'],
                'warehouse' => ['warehouse.view'],
                default => [],
            };

            foreach ($grants as $name) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permissionIds[$name]],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', ['warehouse.view', 'warehouse.manage'])->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
