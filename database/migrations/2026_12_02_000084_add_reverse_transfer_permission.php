<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F5.8 `cash_account.reverse_transfer`
// permission (see docs/phase5/08-f5.8-plan.md
// §0.7) for businesses created before this
// migration. Self-contained: the permission
// name and the template grants are hardcoded
// here, mirroring RoleTemplates::catalog() /
// templates() at the time of writing. The
// Accountant holds it (like reverse_payment);
// the Owner gets all permissions automatically.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'cash_account.reverse_transfer'],
            ['scope' => 'cash_account', 'description' => null, 'created_at' => $now, 'updated_at' => $now],
        );
        $permissionId = (int) DB::table('permissions')->where('name', 'cash_account.reverse_transfer')->value('id');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            if (! in_array($role->template, ['accountant'], true)) {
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
        $id = DB::table('permissions')->where('name', 'cash_account.reverse_transfer')->value('id');

        if ($id !== null) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
