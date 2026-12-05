<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F15.3 `consignment.manage` permission (see
// docs/phase15/03-f15.3-plan.md D7) for businesses created
// before this migration. Self-contained: the permission name
// and the template grants are hardcoded here, mirroring
// RoleTemplates at the time of writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'consignment.manage'],
            ['scope' => 'tenant', 'description' => 'Manage consignment receipts, returns and reports (enforced at F15.3).', 'created_at' => $now, 'updated_at' => $now],
        );
        $permissionId = (int) DB::table('permissions')->where('name', 'consignment.manage')->value('id');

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
        $id = DB::table('permissions')->where('name', 'consignment.manage')->value('id');

        if ($id !== null) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
