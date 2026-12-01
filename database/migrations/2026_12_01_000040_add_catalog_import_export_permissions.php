<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F3.7 `catalog.import` / `catalog.export`
// permissions (see docs/phase3/07-f3.7-plan.md §0.7) for
// businesses created before this migration.
// Self-contained: the permission names and the template
// grants are hardcoded here, mirroring
// RoleTemplates::catalog() / templates() at the time of
// writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $permissions = [
            'catalog.import' => 'Import products from xlsx/csv (enforced at F3.7).',
            'catalog.export' => 'Export the catalog to xlsx/csv (enforced at F3.7).',
        ];

        foreach ($permissions as $name => $description) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => 'tenant', 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
            $permissionId = (int) DB::table('permissions')->where('name', $name)->value('id');

            $roles = DB::table('roles')->select('id', 'template')->get();
            foreach ($roles as $role) {
                if (! in_array($role->template, ['owner', 'manager'], true)) {
                    continue;
                }

                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        foreach (['catalog.import', 'catalog.export'] as $name) {
            $id = DB::table('permissions')->where('name', $name)->value('id');

            if ($id !== null) {
                DB::table('role_permissions')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }
    }
};
