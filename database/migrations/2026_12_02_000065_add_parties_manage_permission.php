<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F5.1 `parties.manage`
// permission (see docs/phase5/01-f5.1-plan.md §0.6)
// for businesses created before this migration.
// Self-contained: the permission name and the template
// grants are hardcoded here, mirroring RoleTemplates
// at the time of writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'parties.manage'],
            ['scope' => 'tenant', 'description' => 'Manage customers and suppliers (enforced at F5.1).', 'created_at' => $now, 'updated_at' => $now],
        );
        $permissionId = (int) DB::table('permissions')->where('name', 'parties.manage')->value('id');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            if (! in_array($role->template, ['owner', 'manager', 'accountant'], true)) {
                continue;
            }

            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->id, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('name', 'parties.manage')->value('id');

        if ($id !== null) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
