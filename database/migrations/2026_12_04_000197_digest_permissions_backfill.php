<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F10.7 owner digest for businesses created
// before this migration: the two permissions (self-contained,
// names/scopes/template grants hardcoded, mirroring
// RoleTemplates at the time of writing — the F10.2 pattern).
// No recipient rows are seeded: the digest is opt-in (D3).
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $grants = [
            'digest.view' => ['owner', 'manager', 'accountant'],
            'digest.manage' => ['owner', 'manager'],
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
        $names = ['digest.view', 'digest.manage'];

        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
