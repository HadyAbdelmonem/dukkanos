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
                'description' => 'Edit member role/scope, suspend, reactivate, or remove members.',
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
            // Cash sessions (F9.2): opening, closing and handing
            // over a physical drawer. The review/approve step is
            // the reconcile permission, not this one.
            'cash_session.manage' => [
                'scope' => 'tenant',
                'description' => 'Open, close and hand over cash sessions.',
            ],
            // Expenses (F9.3): view covers the list and the show
            // page; manage covers create, pay, cancel, attach and
            // the recurring templates. Cashiers see expenses but
            // never create or pay them.
            'expenses.view' => [
                'scope' => 'tenant',
                'description' => 'View expenses and recurring expense templates.',
            ],
            'expenses.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, pay and cancel expenses; manage recurring expense templates (enforced at F9.3).',
            ],
            // Owner transactions (F9.4): owner money moves only
            // by the owner. View is owner + accountant (read-only
            // for the books); manage is owner-only.
            'owner_transactions.view' => [
                'scope' => 'tenant',
                'description' => 'View other income, owner drawings and capital injections.',
            ],
            'owner_transactions.manage' => [
                'scope' => 'tenant',
                'description' => 'Record and reverse other income, owner drawings and capital injections (enforced at F9.4).',
            ],
            // Cheques (F9.5): view covers the list, the show page
            // and the due-date calendar; manage covers recording
            // and every status transition. Cashiers see cheques
            // but never record or transition them.
            'cheques.view' => [
                'scope' => 'tenant',
                'description' => 'View cheques and the due-date calendar.',
            ],
            'cheques.manage' => [
                'scope' => 'tenant',
                'description' => 'Record cheques and run their lifecycle transitions (enforced at F9.5).',
            ],
            // Collections (F9.6): view covers the worklist, the
            // customer detail and the reports; manage covers
            // promises, notes and reminders. Cashiers see the
            // worklist but never record a promise, note or
            // reminder.
            'collections.view' => [
                'scope' => 'tenant',
                'description' => 'View the collections worklist, customer detail and reports.',
            ],
            'collections.manage' => [
                'scope' => 'tenant',
                'description' => 'Record promises, notes and reminders (enforced at F9.6).',
            ],
            // Custody & advances (F9.7): view covers the
            // per-employee balances, the statements and the
            // custody/advance lists; manage covers issuing,
            // settling, returning, repaying and charging
            // shortages. Cashiers see the statements but never
            // move custody or advance money.
            'custody.view' => [
                'scope' => 'tenant',
                'description' => 'View employee custody, advances and statements.',
            ],
            'custody.manage' => [
                'scope' => 'tenant',
                'description' => 'Issue, settle, return and repay custody and advances, and charge shortages (enforced at F9.7).',
            ],
            // Day close (F9.8): view covers the history and the
            // per-account summaries; lock covers creating /
            // refreshing a close, recording actuals and locking the
            // day; post_backdated is the owner-only override that
            // lets a backdated posting land on a locked day.
            'day_close.view' => [
                'scope' => 'tenant',
                'description' => 'View day closes and their per-account summaries.',
            ],
            'day_close.lock' => [
                'scope' => 'tenant',
                'description' => 'Create and refresh day closes, record actuals and lock days (enforced at F9.8).',
            ],
            'day_close.post_backdated' => [
                'scope' => 'tenant',
                'description' => 'Post backdated journals and movements on a locked day (owner only, audited; enforced at F9.8).',
            ],
            // Dashboard (F10.1): view covers the whole executive
            // dashboard; the profit and balance sections keep their
            // own gates (sales.view_profit, cash_account.view_balances).
            'dashboard.view' => [
                'scope' => 'tenant',
                'description' => 'View the executive & account-level dashboard.',
            ],
            // Report library (F10.2): view covers the library and
            // every runner; profit reports and cost columns keep
            // their own gate (sales.view_profit).
            'reports.view' => [
                'scope' => 'tenant',
                'description' => 'View the operational & financial report library.',
            ],
            // Alert center (F10.5): view covers the center and
            // the shared unread count; manage covers rule
            // editing and manual evaluation. Which alerts a
            // viewer actually receives is decided per rule by
            // the rule's own permission (AlertRuleRegistry).
            'alerts.view' => [
                'scope' => 'tenant',
                'description' => 'View the alert center and its unread count.',
            ],
            'alerts.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage alert rules and run a manual evaluation.',
            ],
            // Owner digest (F10.7): view covers the digest
            // history and detail pages; manage covers
            // recipient schedules and manual sends.
            'digest.view' => [
                'scope' => 'tenant',
                'description' => 'View the owner digest history and details.',
            ],
            'digest.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage digest recipients and send a digest now.',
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
            // Bank statements (F11.4): import a bank/wallet
            // statement and match its lines to ledger movements.
            'bank_statement.manage' => [
                'scope' => 'tenant',
                'description' => 'Import bank/wallet statements and match their lines to ledger movements (enforced at F11.4).',
            ],
            // Fixed assets (F11.5): the asset register, monthly
            // straight-line depreciation, and disposal.
            'fixed_assets.view' => [
                'scope' => 'tenant',
                'description' => 'View the fixed-asset register and depreciation schedules (enforced at F11.5).',
            ],
            'fixed_assets.manage' => [
                'scope' => 'tenant',
                'description' => 'Register, depreciate and dispose of fixed assets (enforced at F11.5).',
            ],
            'payment_method.edit_settings' => [
                'scope' => 'tenant',
                'description' => 'Edit payment-method settings (enforced at F5.5).',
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
            'fx.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage currencies and exchange rates (enforced at F14.1).',
            ],
            'landed_cost.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage landed-cost documents (enforced at F14.5).',
            ],
            'installments.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage customer installment plans (enforced at F15.1).',
            ],
            'projects.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage projects and BOQ (enforced at F15.2).',
            ],
            'consignment.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage consignment receipts, returns and reports (enforced at F15.3).',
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
            'hr.view' => [
                'scope' => 'tenant',
                'description' => 'View employees, attendance, leave and payroll.',
            ],
            'hr.manage' => [
                'scope' => 'tenant',
                'description' => 'Manage employees, attendance, leave and employee money movements.',
            ],
            'hr.payroll' => [
                'scope' => 'tenant',
                'description' => 'Create, edit, refresh and close payroll runs.',
            ],
            'parties.export_customer_data' => [
                'scope' => 'tenant',
                'description' => 'Export a customer\'s personal data on request (enforced at F12.10).',
            ],
            'parties.anonymize_customer' => [
                'scope' => 'tenant',
                'description' => 'Anonymize a customer on request (enforced at F12.10, owner only).',
            ],
            'backup.view' => [
                'scope' => 'tenant',
                'description' => 'View the backup center and history (enforced at F12.11).',
            ],
            'backup.manage' => [
                'scope' => 'tenant',
                'description' => 'Run, pause and manage backups (enforced at F12.11).',
            ],
            'support.report' => [
                'scope' => 'tenant',
                'description' => 'File an in-app bug report (enforced at F12.14).',
            ],
            'support.manage' => [
                'scope' => 'tenant',
                'description' => 'View the support queue, change report statuses and attest pilot checklist items (enforced at F12.14).',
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
            'sales.view' => [
                'scope' => 'tenant',
                'description' => 'Preview sales pricing (enforced at F8.1).',
            ],
            'sales.manage' => [
                'scope' => 'tenant',
                'description' => 'Create, edit, post and check out sales invoices (enforced at F8.2).',
            ],
            'sales.approve_price' => [
                'scope' => 'tenant',
                'description' => 'Approve a sale above the discount limit or below cost (enforced at F8.5).',
            ],
            'sales.approve_credit' => [
                'scope' => 'tenant',
                'description' => 'Approve a credit sale above the customer limit or with an overdue balance (enforced at F8.6).',
            ],
            'sales.edit_price' => [
                'scope' => 'tenant',
                'description' => 'Edit a sale line unit price — override the price list (enforced at F8.2).',
            ],
            'sales.cancel_order' => [
                'scope' => 'tenant',
                'description' => 'Cancel a sales order and settle its deposits (enforced at F8.8).',
            ],
            'sales.cancel_invoice' => [
                'scope' => 'tenant',
                'description' => 'Cancel a posted sales invoice via reversal (enforced at F8.10).',
            ],
            'sales.return_unlinked' => [
                'scope' => 'tenant',
                'description' => 'Create a sales return with no invoice (enforced at F8.9).',
            ],
            'sales.view_profit' => [
                'scope' => 'tenant',
                'description' => 'See invoice/line profit and cost (enforced at F8.11).',
            ],
            'sales.view_warranty' => [
                'scope' => 'tenant',
                'description' => 'View warranty cards and claims (enforced at F8.15).',
            ],
            'sales.manage_warranty' => [
                'scope' => 'tenant',
                'description' => 'Register, edit and void warranty cards; file claims and change claim status (enforced at F8.15).',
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
     * Template name => permission names. The Owner and Manager templates get
     * every catalog permission (owner instruction 2026-12-09:
     * the manager has everything); the others get a subset.
     *
     * @return array<string, array<int, string>>
     */
    public static function templates(): array
    {
        $all = array_keys(self::catalog());

        return [
            self::TEMPLATE_OWNER => $all,
            self::TEMPLATE_MANAGER => $all,
            self::TEMPLATE_CASHIER => [
                'business.view',
                'branch.view',
                'cash_account.view',
                'cash_account.view_balances',
                'cash_account.create_receipt',
                'cash_account.create_payment',
                'cash_session.manage',
                'expenses.view',
                'cheques.view',
                'collections.view',
                'custody.view',
                'day_close.view',
                'dashboard.view',
                'reports.view',
                'alerts.view',
                'catalog.view',
                'product.view',
                'sales.view',
                'sales.manage',
                'sales.view_warranty',
                'support.report',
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
                'bank_statement.manage',
                'fixed_assets.view',
                'fixed_assets.manage',
                'expenses.view',
                'expenses.manage',
                'owner_transactions.view',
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
                'digest.view',
                'warehouse.view',
                'warehouse.manage',
                'stock.view',
                'stock.manage',
                'purchase.view',
                'purchase.manage',
                'sales.view',
                'sales.view_profit',
                'sales.view_warranty',
                'catalog.view',
                'tax.manage',
                'fx.manage',
                'landed_cost.manage',
                'installments.manage',
                'projects.manage',
                'consignment.manage',
                'accounting.manage',
                'parties.manage',
                'parties.export_customer_data',
                'hr.view',
                'hr.manage',
                'hr.payroll',
                'cash_account.manage',
                'product.view',
                'price_history.view',
                'support.report',
            ],
            self::TEMPLATE_WAREHOUSE => [
                'business.view',
                'branch.view',
                'alerts.view',
                'catalog.view',
                'catalog.print_labels',
                'catalog.scale_manage',
                'catalog.cable_manage',
                'product.view',
                'warehouse.view',
                'stock.view',
                'support.report',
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

    /**
     * Permission groups in sidebar order: group key => permission
     * names. Group labels live in lang/{ar,en}/roles.php under
     * `groups`, permission labels under `permissions` (nested by
     * dot segments), so the owner reads the same Arabic names as
     * the sidebar. Every catalog permission belongs to exactly
     * one group (asserted by RoleTest).
     *
     * @return array<string, array<int, string>>
     */
    public static function permissionGroups(): array
    {
        return [
            'dashboard' => [
                'dashboard.view',
                'alerts.view',
                'digest.view',
                'digest.manage',
            ],
            'sales' => [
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
            ],
            'purchasing' => [
                'purchase.view',
                'purchase.manage',
                'landed_cost.manage',
                'consignment.manage',
            ],
            'inventory' => [
                'warehouse.view',
                'warehouse.manage',
                'stock.view',
                'stock.manage',
            ],
            'catalog' => [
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
            ],
            'parties' => [
                'parties.manage',
                'parties.export_customer_data',
                'parties.anonymize_customer',
            ],
            'finance' => [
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
            ],
            'accounting' => [
                'accounting.manage',
                'fixed_assets.view',
                'fixed_assets.manage',
            ],
            'tax' => [
                'tax.manage',
            ],
            'reports' => [
                'reports.view',
            ],
            'projects' => [
                'projects.manage',
            ],
            'hr' => [
                'hr.view',
                'hr.manage',
                'hr.payroll',
            ],
            'settings' => [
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
            ],
        ];
    }

    /** Sidebar group key for a permission, or null if unknown. */
    public static function groupForPermission(string $permission): ?string
    {
        foreach (self::permissionGroups() as $group => $permissions) {
            if (in_array($permission, $permissions, true)) {
                return $group;
            }
        }

        return null;
    }
}
