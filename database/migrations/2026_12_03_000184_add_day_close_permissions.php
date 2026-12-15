<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F9.8 day-close permissions for businesses created
// before this migration. Self-contained: names, scopes and
// template grants are hardcoded here, mirroring RoleTemplates
// at the time of writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $grants = [
            'day_close.view' => ['owner', 'manager', 'accountant', 'cashier'],
            'day_close.lock' => ['owner', 'manager', 'accountant'],
            'day_close.post_backdated' => ['owner'],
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
    }

    public function down(): void
    {
        $names = ['day_close.view', 'day_close.lock', 'day_close.post_backdated'];

        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
