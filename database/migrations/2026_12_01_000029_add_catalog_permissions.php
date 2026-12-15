<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F3.1 catalog permissions (see
// docs/phase3/01-f3.1-plan.md §0.8) for businesses created before
// this migration. Self-contained: the permission names and the
// template grants are hardcoded here, mirroring
// RoleTemplates::catalog() / templates() at the time of writing,
// so the migration never depends on later edits to that class.
return new class extends Migration
{
    /** @var array<string, string> permission name => scope */
    private array $permissions = [
        'catalog.view' => 'tenant',
        'product.view' => 'tenant',
        'product.create' => 'tenant',
        'product.update' => 'tenant',
        'product.archive' => 'tenant',
        'category.manage' => 'tenant',
        'brand.manage' => 'tenant',
    ];

    /** @var array<string, array<int, string>> template => permissions */
    private array $grants = [
        'manager' => [
            'catalog.view',
            'product.view',
            'product.create',
            'product.update',
            'product.archive',
            'category.manage',
            'brand.manage',
        ],
        'cashier' => [
            'catalog.view',
            'product.view',
        ],
        'accountant' => [
            'catalog.view',
            'product.view',
        ],
        'warehouse' => [
            'catalog.view',
            'product.view',
        ],
    ];

    public function up(): void
    {
        $now = now();

        $permissionIds = [];
        foreach ($this->permissions as $name => $scope) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['scope' => $scope, 'description' => null, 'created_at' => $now, 'updated_at' => $now],
            );
            $permissionIds[$name] = (int) DB::table('permissions')->where('name', $name)->value('id');
        }

        $roles = DB::table('roles')->select('id', 'business_id', 'template')->get();
        foreach ($roles as $role) {
            $names = $role->template === 'owner'
                ? array_keys($this->permissions)
                : ($this->grants[$role->template] ?? []);

            foreach ($names as $name) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permissionIds[$name]],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')
            ->whereIn('name', array_keys($this->permissions))
            ->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
