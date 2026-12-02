<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

/**
 * The permission catalog and the role templates (F2.4). The SINGLE
 * source of truth, used by the permissions seed (migration
 * 000012), the template seeder (SeedBusinessRoles), the data
 * migration (000015), and the tests.
 *
 * The catalog grows as features arrive: each later feature adds
 * its permissions here (and to the templates it belongs to) and
 * seeds them in its own migration.
 */
final class RoleTemplates
{
    public const TEMPLATE_OWNER = 'owner';

    public const TEMPLATE_MANAGER = 'manager';

    public const TEMPLATE_CASHIER = 'cashier';

    public const TEMPLATE_ACCOUNTANT = 'accountant';

    public const TEMPLATE_WAREHOUSE = 'warehouse';

    public const TEMPLATE_CUSTOM = 'custom';

    public const TEMPLATES = [
        self::TEMPLATE_OWNER,
        self::TEMPLATE_MANAGER,
        self::TEMPLATE_CASHIER,
        self::TEMPLATE_ACCOUNTANT,
        self::TEMPLATE_WAREHOUSE,
    ];

    /**
     * The global permission catalog: name => scope + description.
     *
     * @return array<string, array{scope: string, description: string}>
     */
    public static function catalog(): array
    {
        return [
            'business.view' => [
                'scope' => 'tenant',
                'description' => 'View the business and its branches.',
            ],
            'business.update' => [
                'scope' => 'tenant',
                'description' => 'Edit the business name and activity type.',
            ],
            'business.archive' => [
                'scope' => 'tenant',
                'description' => 'Archive the business and its branches.',
            ],
            'business.settings.view' => [
                'scope' => 'tenant',
                'description' => 'View business settings.',
            ],
            'business.settings.update' => [
                'scope' => 'tenant',
                'description' => 'Edit business settings.',
            ],
            'branch.view' => [
                'scope' => 'branch',
                'description' => 'View a branch.',
            ],
            'branch.create' => [
                'scope' => 'branch',
                'description' => 'Create branches.',
            ],
            'branch.update' => [
                'scope' => 'branch',
                'description' => 'Edit a branch.',
            ],
            'branch.archive' => [
                'scope' => 'branch',
                'description' => 'Archive a branch.',
            ],
            'branch.settings.set' => [
                'scope' => 'branch',
                'description' => 'Set branch settings.',
            ],
            'members.view' => [
                'scope' => 'tenant',
                'description' => 'View business members.',
            ],
            'members.invite' => [
                'scope' => 'tenant',
                'description' => 'Invite users into the business.',
            ],
            'members.manage' => [
                'scope' => 'tenant',
                'description' => 'Suspend, reactivate, or remove members.',
            ],
            'roles.view' => [
                'scope' => 'tenant',
                'description' => 'View roles and their permissions.',
            ],
            'roles.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit, or delete custom roles.',
            ],
            'audit.view' => [
                'scope' => 'tenant',
                'description' => 'View the business audit log.',
            ],
            'attachments.view' => [
                'scope' => 'tenant',
                'description' => 'View and download business attachments.',
            ],
            'attachments.upload' => [
                'scope' => 'tenant',
                'description' => 'Upload business attachments.',
            ],
            'attachments.delete' => [
                'scope' => 'tenant',
                'description' => 'Delete business attachments.',
            ],
            // Cash-account permissions (F2.9). The workflow
            // permissions (receipt/payment, transfer, reversal,
            // reconcile, export) are DEFINED here and enforced by
            // their features (F5.6/F5.8/F5.9); the view permissions
            // are enforced by F2.9's cash-account pages.
            'cash_account.view' => [
                'scope' => 'cash_account',
                'description' => 'View a cash account.',
            ],
            'cash_account.view_balances' => [
                'scope' => 'cash_account',
                'description' => 'View a cash account balance.',
            ],
            'cash_account.view_ledger' => [
                'scope' => 'cash_account',
                'description' => 'View a cash account movement ledger.',
            ],
            'cash_account.create_receipt' => [
                'scope' => 'cash_account',
                'description' => 'Create a receipt into a cash account (enforced at F5.6).',
            ],
            'cash_account.create_payment' => [
                'scope' => 'cash_account',
                'description' => 'Create a payment from a cash account (enforced at F5.6).',
            ],
            'cash_account.transfer' => [
                'scope' => 'cash_account',
                'description' => 'Transfer between cash accounts (enforced at F5.8).',
            ],
            'cash_account.approve_transfer' => [
                'scope' => 'cash_account',
                'description' => 'Approve a cash transfer (enforced at F5.8).',
            ],
            'cash_account.reverse_payment' => [
                'scope' => 'cash_account',
                'description' => 'Reverse a payment (enforced at F5.6).',
            ],
            'cash_account.reverse_transfer' => [
                'scope' => 'cash_account',
                'description' => 'Reverse an internal transfer (enforced at F5.8).',
            ],
            'cash_account.reconcile' => [
                'scope' => 'cash_account',
                'description' => 'Reconcile a cash account (enforced at F5.9).',
            ],
            'cash_account.export_statement' => [
                'scope' => 'cash_account',
                'description' => 'Export a cash account statement (enforced at F5.9).',
            ],
            'payment_method.edit_settings' => [
                'scope' => 'tenant',
                'description' => 'Edit payment-method settings (enforced at F5.5).',
            ],
            'backup.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage backup settings (enforced at F12.11).',
            ],
            'catalog.view' => [
                'scope' => 'tenant',
                'description' => 'View the catalog (categories, brands, products).',
            ],
            'catalog.import' => [
                'scope' => 'tenant',
                'description' => 'Import products from xlsx/csv (enforced at F3.7).',
            ],
            'catalog.export' => [
                'scope' => 'tenant',
                'description' => 'Export the catalog to xlsx/csv (enforced at F3.7).',
            ],
            'catalog.print_labels' => [
                'scope' => 'tenant',
                'description' => 'Print barcode labels (enforced at F3.8).',
            ],
            'tax.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage tax rates and VAT settings (enforced at F3.9).',
            ],
            'catalog.scale_manage' => [
                'scope' => 'tenant',
                'description' => 'Manage scale barcode settings (enforced at F3.10).',
            ],
            'catalog.cable_manage' => [
                'scope' => 'tenant',
                'description' => 'Manage cable rolls (enforced at F3.12).',
            ],
            'accounting.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage the chart of accounts (enforced at F4.1).',
            ],
            'parties.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage customers and suppliers (enforced at F5.1).',
            ],
            'cash_account.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage cash accounts (enforced at F5.4).',
            ],
            'warehouse.view' => [
                'scope' => 'warehouse',
                'description' => 'View a warehouse.',
            ],
            'warehouse.manage' => [
                'scope' => 'warehouse',
                'description' => 'Manage warehouse master data (enforced at F6.1).',
            ],
            'stock.view' => [
                'scope' => 'warehouse',
                'description' => 'View stock ledgers and balances.',
            ],
            'stock.manage' => [
                'scope' => 'warehouse',
                'description' => 'Record and reverse stock movements (enforced at F6.2).',
            ],
            'purchase.view' => [
                'scope' => 'tenant',
                'description' => 'View purchase invoices and receipts.',
            ],
            'purchase.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit and post purchase invoices (enforced at F7.1).',
            ],
            'product.view' => [
                'scope' => 'tenant',
                'description' => 'View product details.',
            ],
            'product.create' => [
                'scope' => 'tenant',
                'description' => 'Create products, variants, attributes and aliases.',
            ],
            'product.update' => [
                'scope' => 'tenant',
                'description' => 'Edit products, variants, attributes and aliases.',
            ],
            'product.archive' => [
                'scope' => 'tenant',
                'description' => 'Archive products (and their variants).',
            ],
            'category.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit and archive categories.',
            ],
            'brand.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit and archive brands.',
            ],
            'unit.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit and delete units of measure.',
            ],
            'price_list.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit and archive price lists.',
            ],
            'price.manage' => [
                'scope' => 'tenant',
                'description' => 'Set and remove product prices, floors and margins.',
            ],
            'price_history.view' => [
                'scope' => 'tenant',
                'description' => 'View price history.',
            ],
            'price.bulk_update' => [
                'scope' => 'tenant',
                'description' => 'Preview, apply and undo bulk price updates.',
            ],
        ];
    }

    /**
     * Template name => permission names. The Owner template gets
     * every catalog permission; the others get a subset.
     *
     * @return array<string, array<int, string>>
     */
    public static function templates(): array
    {
        $all = array_keys(self::catalog());

        return [
            self::TEMPLATE_OWNER => $all,
            self::TEMPLATE_MANAGER => [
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
                'warehouse.view',
                'warehouse.manage',
                'stock.view',
                'stock.manage',
                'purchase.view',
                'purchase.manage',
                'payment_method.edit_settings',
                'catalog.view',
                'catalog.import',
                'catalog.export',
                'catalog.print_labels',
                'catalog.scale_manage',
                'catalog.cable_manage',
                'tax.manage',
                'accounting.manage',
                'parties.manage',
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
            ],
            self::TEMPLATE_CASHIER => [
                'business.view',
                'branch.view',
                'cash_account.view',
                'cash_account.view_balances',
                'cash_account.create_receipt',
                'cash_account.create_payment',
                'catalog.view',
                'product.view',
            ],
            self::TEMPLATE_ACCOUNTANT => [
                'business.view',
                'business.settings.view',
                'branch.view',
                'audit.view',
                'attachments.view',
                'cash_account.view',
                'cash_account.view_balances',
                'cash_account.view_ledger',
                'cash_account.reverse_payment',
                'cash_account.reverse_transfer',
                'cash_account.reconcile',
                'cash_account.export_statement',
                'warehouse.view',
                'warehouse.manage',
                'stock.view',
                'stock.manage',
                'purchase.view',
                'purchase.manage',
                'catalog.view',
                'tax.manage',
                'accounting.manage',
                'parties.manage',
                'cash_account.manage',
                'product.view',
                'price_history.view',
            ],
            self::TEMPLATE_WAREHOUSE => [
                'business.view',
                'branch.view',
                'catalog.view',
                'catalog.print_labels',
                'catalog.scale_manage',
                'catalog.cable_manage',
                'product.view',
                'warehouse.view',
                'stock.view',
            ],
        ];
    }

    /**
     * Display names for the five templates (used by seeders).
     *
     * @return array<string, string>
     */
    public static function templateNames(): array
    {
        return [
            self::TEMPLATE_OWNER => 'Owner',
            self::TEMPLATE_MANAGER => 'Manager',
            self::TEMPLATE_CASHIER => 'Cashier',
            self::TEMPLATE_ACCOUNTANT => 'Accountant',
            self::TEMPLATE_WAREHOUSE => 'Warehouse',
        ];
    }
}
