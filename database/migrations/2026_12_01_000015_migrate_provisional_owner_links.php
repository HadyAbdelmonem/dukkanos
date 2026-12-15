<?php

use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migrate the provisional owner links into memberships (F2.4,
     * plan §0.6). For every existing business: seed its five
     * template roles and make its `owner_user_id` an active member
     * holding the Owner role. Users with `is_owner = true` who own
     * no business get no membership. Then drop both provisional
     * columns.
     *
     * ORDER MATTERS (sqlite): the provisional links are read into
     * memory FIRST, the columns are dropped SECOND, and the
     * memberships are inserted LAST. On sqlite a column drop
     * rebuilds the table (create temp → copy → drop original →
     * rename), and `PRAGMA foreign_keys = 0` is a no-op inside a
     * transaction — so the rebuild runs with FK enforcement ON and
     * dropping the `businesses` table cascades into
     * `business_members` (ON DELETE CASCADE). Dropping the columns
     * while `business_members` is still empty loses nothing; the
     * memberships are inserted only after every rebuild is done.
     * (On MySQL the drops are native ALTERs and the order would not
     * matter — but the order is safe on both.)
     *
     * The template seeding here mirrors SeedBusinessRoles but uses
     * raw queries: migrations must stay self-contained (the service
     * may change after this migration has run).
     */
    public function up(): void
    {
        // 1. Read the provisional links into memory.
        $owners = DB::table('businesses')->get(['id', 'owner_user_id']);

        // 2. Drop the provisional columns. The foreign key AND the
        // index must each be dropped in their own step BEFORE the
        // column: on sqlite, dropping a column rebuilds the table
        // while keeping the key/index definitions, and sqlite then
        // rejects the rebuild ("unknown column owner_user_id in
        // foreign key definition" / "error in index
        // businesses_owner_user_id_index").
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropForeign(['owner_user_id']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropIndex(['owner_user_id']);
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn('owner_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_owner');
        });

        // 3. Seed template roles + insert the memberships.
        $now = now();

        $permissionIds = DB::table('permissions')
            ->pluck('id', 'name')
            ->all();

        foreach ($owners as $business) {
            $roleIds = [];

            foreach (RoleTemplates::templates() as $template => $permissionNames) {
                $roleId = DB::table('roles')->where([
                    'business_id' => $business->id,
                    'template' => $template,
                ])->value('id');

                if ($roleId === null) {
                    $roleId = DB::table('roles')->insertGetId([
                        'business_id' => $business->id,
                        'name' => RoleTemplates::templateNames()[$template],
                        'template' => $template,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $roleIds[$template] = $roleId;

                foreach ($permissionNames as $permissionName) {
                    if (! isset($permissionIds[$permissionName])) {
                        continue;
                    }

                    DB::table('role_permissions')->updateOrInsert(
                        [
                            'role_id' => $roleId,
                            'permission_id' => $permissionIds[$permissionName],
                        ],
                        ['created_at' => $now, 'updated_at' => $now],
                    );
                }
            }

            DB::table('business_members')->updateOrInsert(
                [
                    'business_id' => $business->id,
                    'user_id' => $business->owner_user_id,
                ],
                [
                    'status' => 'active',
                    'invited_at' => $now,
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );

            // updateOrInsert returns bool, so fetch the member id
            // for the role assignment.
            $memberId = DB::table('business_members')->where([
                'business_id' => $business->id,
                'user_id' => $business->owner_user_id,
            ])->value('id');

            DB::table('member_roles')->updateOrInsert(
                [
                    'business_member_id' => $memberId,
                    'role_id' => $roleIds[RoleTemplates::TEMPLATE_OWNER],
                    'branch_id' => null,
                    'warehouse_id' => null,
                    'cash_account_id' => null,
                ],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_owner')->default(false);
        });

        // The membership rows created by up() stay: the down
        // migration restores the columns, not the provisional
        // linkage (re-running up() would re-derive it).
    }
};
