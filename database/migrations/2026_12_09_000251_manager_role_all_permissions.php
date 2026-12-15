<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner instruction 2026-12-09: the Manager template gets every
// catalog permission, exactly like the Owner. RoleTemplates now
// seeds new businesses that way; this backfills the manager
// template role of businesses created before the change.
// Self-contained: the catalog names are hardcoded here, mirroring
// RoleTemplates at the time of writing. Idempotent.
return new class extends Migration
{
    /** @var array<int, string> */
    private array $catalog = [
        'business.view',
        'business.update',
        'business.archive',
        'business.settings.view',
        'business.settings.update',
        'branch.view',
        'branch.create',
        'branch.update',
        'branch.archive',
        'branch.settings.set',
        'members.view',
        'members.invite',
        'members.manage',
        'roles.view',
        'roles.manage',
        'audit.view',
        'attachments.view',
        'attachments.upload',
        'attachments.delete',
        'alerts.manage',
        'backup.view',
        'backup.manage',
        'support.report',
        'support.manage',
        'dashboard.view',
        'alerts.view',
        'digest.view',
        'digest.manage',
        'sales.view',
        'sales.manage',
        'sales.approve_price',
        'sales.approve_credit',
        'sales.edit_price',
        'sales.cancel_order',
        'sales.cancel_invoice',
        'sales.return_unlinked',
        'sales.view_profit',
        'sales.view_warranty',
        'sales.manage_warranty',
        'collections.view',
        'collections.manage',
        'installments.manage',
        'purchase.view',
        'purchase.manage',
        'landed_cost.manage',
        'consignment.manage',
        'warehouse.view',
        'warehouse.manage',
        'stock.view',
        'stock.manage',
        'catalog.view',
        'catalog.import',
        'catalog.export',
        'catalog.print_labels',
        'catalog.scale_manage',
        'catalog.cable_manage',
        'product.view',
        'product.create',
        'product.update',
        'product.archive',
        'category.manage',
        'brand.manage',
        'unit.manage',
        'price_list.manage',
        'price.manage',
        'price_history.view',
        'price.bulk_update',
        'parties.manage',
        'parties.export_customer_data',
        'parties.anonymize_customer',
        'cash_account.view',
        'cash_account.view_balances',
        'cash_account.view_ledger',
        'cash_account.create_receipt',
        'cash_account.create_payment',
        'cash_account.transfer',
        'cash_account.approve_transfer',
        'cash_account.reverse_payment',
        'cash_account.reverse_transfer',
        'cash_account.reconcile',
        'cash_account.export_statement',
        'cash_account.manage',
        'cash_session.manage',
        'expenses.view',
        'expenses.manage',
        'owner_transactions.view',
        'owner_transactions.manage',
        'cheques.view',
        'cheques.manage',
        'custody.view',
        'custody.manage',
        'day_close.view',
        'day_close.lock',
        'day_close.post_backdated',
        'bank_statement.manage',
        'payment_method.edit_settings',
        'fx.manage',
        'accounting.manage',
        'fixed_assets.view',
        'fixed_assets.manage',
        'tax.manage',
        'reports.view',
        'projects.manage',
    ];

    /**
     * Permissions the manager template had before this change.
     *
     * @var list<string>
     */
    private array $previousManager = [
        'business.view',
        'business.settings.view',
        'branch.view',
        'branch.create',
        'branch.update',
        'branch.archive',
        'branch.settings.set',
        'members.view',
        'members.invite',
        'roles.view',
        'audit.view',
        'attachments.view',
        'attachments.upload',
        'cash_account.view',
        'cash_account.view_balances',
        'cash_account.view_ledger',
        'cash_account.create_receipt',
        'cash_account.create_payment',
        'cash_account.transfer',
        'cash_account.approve_transfer',
        'cash_account.export_statement',
        'bank_statement.manage',
        'fixed_assets.view',
        'fixed_assets.manage',
        'backup.view',
        'backup.manage',
        'support.report',
        'support.manage',
        'cash_session.manage',
        'expenses.view',
        'expenses.manage',
        'cheques.view',
        'cheques.manage',
        'collections.view',
        'collections.manage',
        'custody.view',
        'custody.manage',
        'day_close.view',
        'day_close.lock',
        'dashboard.view',
        'reports.view',
        'alerts.view',
        'alerts.manage',
        'digest.view',
        'digest.manage',
        'warehouse.view',
        'warehouse.manage',
        'stock.view',
        'stock.manage',
        'purchase.view',
        'purchase.manage',
        'sales.view',
        'sales.manage',
        'sales.approve_price',
        'sales.approve_credit',
        'sales.edit_price',
        'sales.cancel_order',
        'sales.cancel_invoice',
        'sales.return_unlinked',
        'sales.view_profit',
        'sales.view_warranty',
        'sales.manage_warranty',
        'payment_method.edit_settings',
        'catalog.view',
        'catalog.import',
        'catalog.export',
        'catalog.print_labels',
        'catalog.scale_manage',
        'catalog.cable_manage',
        'tax.manage',
        'fx.manage',
        'landed_cost.manage',
        'installments.manage',
        'projects.manage',
        'consignment.manage',
        'accounting.manage',
        'parties.manage',
        'parties.export_customer_data',
        'cash_account.manage',
        'product.view',
        'product.create',
        'product.update',
        'product.archive',
        'category.manage',
        'brand.manage',
        'unit.manage',
        'price_list.manage',
        'price.manage',
        'price_history.view',
        'price.bulk_update',
    ];

    public function up(): void
    {
        $now = now();
        $permissionIds = DB::table('permissions')
            ->whereIn('name', $this->catalog)
            ->pluck('id');

        $managerRoleIds = DB::table('roles')
            ->where('template', 'manager')
            ->pluck('id');

        foreach ($managerRoleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        $added = array_values(array_diff($this->catalog, $this->previousManager));
        $permissionIds = DB::table('permissions')->whereIn('name', $added)->pluck('id');
        $managerRoleIds = DB::table('roles')->where('template', 'manager')->pluck('id');

        DB::table('role_permissions')
            ->whereIn('role_id', $managerRoleIds)
            ->whereIn('permission_id', $permissionIds)
            ->delete();
    }
};
