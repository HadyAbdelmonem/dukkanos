<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Seed the `audit.view` permission (F2.6) and grant it to the
     * Owner, Manager, and Accountant template roles of every
     * existing business. Insert-if-missing throughout, so the
     * migration is idempotent. The permission row is hardcoded
     * (self-contained — migrations must not depend on the
     * RoleTemplates service, which may change later).
     */
    public function up(): void
    {
        $now = now();

        $permissionId = DB::table('permissions')
            ->where('name', 'audit.view')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'audit.view',
                'scope' => 'tenant',
                'description' => 'View the business audit log.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleIds = DB::table('roles')
            ->whereIn('template', ['owner', 'manager', 'accountant'])
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', 'audit.view')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::table('role_permissions')
            ->where('permission_id', $permissionId)
            ->delete();

        DB::table('permissions')
            ->where('id', $permissionId)
            ->delete();
    }
};
