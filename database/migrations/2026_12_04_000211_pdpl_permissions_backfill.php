<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F12.10 PDPL permissions for businesses created
// before this migration. Self-contained (names/scopes/template
// grants hardcoded, the F10.2/F11.5 pattern).
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $grants = [
            'parties.export_customer_data' => ['owner', 'manager', 'accountant'],
            'parties.anonymize_customer' => ['owner'],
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
        $names = ['parties.export_customer_data', 'parties.anonymize_customer'];

        $ids = DB::table('permissions')->whereIn('name', $names)->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
