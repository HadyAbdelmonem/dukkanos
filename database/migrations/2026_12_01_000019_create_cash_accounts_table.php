<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cash accounts (F2.9, E2.5/E2.6). Minimal master data only:
     * identity + scope + recorded opening balance. The ledger
     * (F5.7), transfers (F5.8), reconciliation (F5.9), payments
     * (F5.6), payment-methods table (F5.5) and the remaining
     * F5.4 master-data columns (assigned users, allowed methods,
     * reconciliation policy, overdraft policy) arrive with Phase 5.
     *
     * Also adds the `cash_account_id` FK on `member_roles` (left
     * plain in F2.4 migration 000014) and backfills the eleven
     * F2.9 permissions into the catalog, granting them to the
     * template roles (same pattern as 000016/000017).
     */
    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('type');
            $table->string('currency', 3)->default('EGP');
            $table->string('status')->default('active');
            $table->string('masked_identifier')->nullable();
            $table->decimal('opening_balance', 18, 4)->default(0);
            $table->date('opening_date')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'status'], 'cash_accounts_tenant_status_index');
        });

        Schema::table('member_roles', function (Blueprint $table) {
            $table->foreign('cash_account_id')->references('id')->on('cash_accounts')->nullOnDelete();
        });

        $now = now();

        $grants = [
            'cash_account.view' => ['owner', 'manager', 'accountant', 'cashier'],
            'cash_account.view_balances' => ['owner', 'manager', 'accountant', 'cashier'],
            'cash_account.view_ledger' => ['owner', 'manager', 'accountant'],
            'cash_account.create_receipt' => ['owner', 'manager', 'cashier'],
            'cash_account.create_payment' => ['owner', 'manager', 'cashier'],
            'cash_account.transfer' => ['owner', 'manager'],
            'cash_account.approve_transfer' => ['owner', 'manager'],
            'cash_account.reverse_payment' => ['owner', 'accountant'],
            'cash_account.reconcile' => ['owner', 'accountant'],
            'cash_account.export_statement' => ['owner', 'manager', 'accountant'],
            'payment_method.edit_settings' => ['owner', 'manager'],
            'backup.manage' => ['owner'],
        ];

        $scopes = [
            'cash_account.view' => 'cash_account',
            'cash_account.view_balances' => 'cash_account',
            'cash_account.view_ledger' => 'cash_account',
            'cash_account.create_receipt' => 'cash_account',
            'cash_account.create_payment' => 'cash_account',
            'cash_account.transfer' => 'cash_account',
            'cash_account.approve_transfer' => 'cash_account',
            'cash_account.reverse_payment' => 'cash_account',
            'cash_account.reconcile' => 'cash_account',
            'cash_account.export_statement' => 'cash_account',
            'payment_method.edit_settings' => 'tenant',
            'backup.manage' => 'tenant',
        ];

        foreach ($grants as $name => $templates) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $name,
                    'scope' => $scopes[$name],
                    'description' => "F2.9 permission: {$name}.",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $roleIds = DB::table('roles')->whereIn('template', $templates)->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        Schema::table('member_roles', function (Blueprint $table) {
            $table->dropForeign(['cash_account_id']);
        });

        Schema::dropIfExists('cash_accounts');

        $permissionIds = DB::table('permissions')
            ->whereIn('name', [
                'cash_account.view',
                'cash_account.view_balances',
                'cash_account.view_ledger',
                'cash_account.create_receipt',
                'cash_account.create_payment',
                'cash_account.transfer',
                'cash_account.approve_transfer',
                'cash_account.reverse_payment',
                'cash_account.reconcile',
                'cash_account.export_statement',
                'payment_method.edit_settings',
                'backup.manage',
            ])
            ->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
