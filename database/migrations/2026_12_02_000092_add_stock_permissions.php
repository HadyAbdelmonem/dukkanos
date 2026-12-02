<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F6.2 `stock.view` and
// `stock.manage` permissions (see
// docs/phase6/02-f6.2-plan.md §0.6) for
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

        foreach (['stock.view', 'stock.manage'] as $name) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => 'warehouse', 'description' => null, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['stock.view', 'stock.manage'])
            ->pluck('id', 'name');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            $grants = match ($role->template) {
                'manager', 'accountant' => ['stock.view', 'stock.manage'],
                'warehouse' => ['stock.view'],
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
        $ids = DB::table('permissions')->whereIn('name', ['stock.view', 'stock.manage'])->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
