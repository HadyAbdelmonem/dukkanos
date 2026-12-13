<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * HR permissions (Dec 2026): hr.view / hr.manage / hr.payroll replace
 * the borrowed parties.manage gate, so managing customers no longer
 * exposes salaries and national ids.
 *
 * Backfill mirrors RoleTemplates at the time of writing: owner and
 * manager and the accountant get all three (the accountant also
 * edits employee master data, per Hady 13 Dec 2026), cashier
 * and warehouse get none. Idempotent via updateOrInsert, following
 * the consignment.manage backfill (000246).
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private array $permissions = [
        'hr.view' => 'View employees, attendance, leave and payroll.',
        'hr.manage' => 'Manage employees, attendance, leave and employee money movements.',
        'hr.payroll' => 'Create, edit, refresh and close payroll runs.',
    ];

    /** @var array<string, list<string>> */
    private array $grants = [
        'owner' => ['hr.view', 'hr.manage', 'hr.payroll'],
        'manager' => ['hr.view', 'hr.manage', 'hr.payroll'],
        'accountant' => ['hr.view', 'hr.manage', 'hr.payroll'],
    ];

    public function up(): void
    {
        $now = now();
        $ids = [];

        foreach ($this->permissions as $name => $description) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => 'tenant', 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
            $ids[$name] = (int) DB::table('permissions')->where('name', $name)->value('id');
        }

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            foreach ($this->grants[$role->template] ?? [] as $name) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $ids[$name]],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_keys($this->permissions))->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
