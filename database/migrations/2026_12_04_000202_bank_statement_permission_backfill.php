<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F11.4 bank-statement permission for businesses
// created before this migration: self-contained, names/scopes/
// template grants hardcoded, mirroring RoleTemplates at the time
// of writing (the F10.2 pattern).
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $grants = [
            'bank_statement.manage' => ['owner', 'manager', 'accountant'],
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
        $names = ['bank_statement.manage'];

        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
