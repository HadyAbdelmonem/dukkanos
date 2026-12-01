<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F3.9 `tax.manage` permission (see
// docs/phase3/09-f3.9-plan.md §0.6) for businesses
// created before this migration. Self-contained: the
// permission name and the template grants are hardcoded
// here, mirroring RoleTemplates at the time of writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'tax.manage'],
            ['scope' => 'tenant', 'description' => 'Manage tax rates and VAT settings (enforced at F3.9).', 'created_at' => $now, 'updated_at' => $now],
        );
        $permissionId = (int) DB::table('permissions')->where('name', 'tax.manage')->value('id');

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
        $id = DB::table('permissions')->where('name', 'tax.manage')->value('id');

        if ($id !== null) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
