<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F3.8 `catalog.print_labels` permission
// (see docs/phase3/08-f3.8-plan.md §0.7) for businesses
// created before this migration. Self-contained: the
// permission name and the template grants are hardcoded
// here, mirroring RoleTemplates::catalog() / templates()
// at the time of writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'catalog.print_labels'],
            ['scope' => 'tenant', 'description' => 'Print barcode labels (enforced at F3.8).', 'created_at' => $now, 'updated_at' => $now],
        );
        $permissionId = (int) DB::table('permissions')->where('name', 'catalog.print_labels')->value('id');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            if (! in_array($role->template, ['owner', 'manager', 'warehouse'], true)) {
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
        $id = DB::table('permissions')->where('name', 'catalog.print_labels')->value('id');

        if ($id !== null) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
