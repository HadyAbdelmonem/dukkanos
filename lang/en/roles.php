<?php

declare(strict_types=1);

return [
    'created' => 'Role created.',
    'updated' => 'Role updated.',
    'deleted' => 'Role deleted.',
    'cannot_rename_template' => 'A template role cannot be renamed.',
    'cannot_delete_template' => 'A template role cannot be deleted. The five templates are permanent.',
    'roles' => 'Roles',
    'no_roles' => 'No roles yet.',
    'create_role' => 'Create custom role',
    'edit_role' => 'Edit role',
    'template' => 'Template',
    'custom' => 'Custom',
    'name' => 'Name',
    'permissions_title' => 'Permissions',
    'delete' => 'Delete',
    'delete_confirm' => 'The role will be deleted and its member assignments removed. This cannot be undone.',
    'template_note' => 'A template role’s permissions can be edited, but it cannot be renamed or deleted.',
    'permission_count' => 'Permissions',
    'select_all' => 'Select all',
    'clear_all' => 'Clear',
    'search_permissions' => 'Search permissions…',
    'selected_count' => 'selected',
    'all_permissions' => 'All permissions',
    'no_permissions' => 'No permissions',
    'roles_intro' => 'Each role controls what a member sees and can do; permissions are grouped like the sidebar.',
    'search_roles' => 'Search roles…',
    'all_roles' => 'All roles',
    'member_count' => 'Members',
    'no_matching_roles' => 'No roles match the search or type.',
    'templates' => [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'cashier' => 'Cashier',
        'accountant' => 'Accountant',
        'warehouse' => 'Warehouse keeper',
        'custom' => 'Custom role',
    ],
    'groups' => [
        'dashboard' => 'Dashboard',
        'sales' => 'Sales',
        'purchasing' => 'Purchasing',
        'inventory' => 'Inventory',
        'catalog' => 'Catalog',
        'parties' => 'Customers & suppliers',
        'finance' => 'Finance & treasury',
        'accounting' => 'Accounting',
        'tax' => 'Taxes',
        'reports' => 'Reports',
        'projects' => 'Projects',
        'hr' => 'Employees & payroll',
        'settings' => 'Settings',
    ],
    // Permission labels, keyed by the catalog permission name
    // (nested by its dot segments), grouped in the UI by the
    // sidebar groups above. Every catalog permission must
    // have a label here (asserted by RoleTest).
    'permissions' => [
        'dashboard' => [
            'view' => 'View dashboard',
        ],
        'alerts' => [
            'view' => 'View alerts',
            'manage' => 'Manage alert rules',
        ],
        'digest' => [
            'view' => 'View owner digest',
            'manage' => 'Manage owner digest',
        ],
        'sales' => [
            'view' => 'View sales invoices, quotations and orders',
            'manage' => 'Create, edit and post sales invoices',
            'approve_price' => 'Approve price/discount above limit',
            'approve_credit' => 'Approve credit sale above limit',
            'edit_price' => 'Edit sale unit price',
            'cancel_order' => 'Cancel sales orders',
            'cancel_invoice' => 'Cancel posted sales invoices',
            'return_unlinked' => 'Create unlinked sales returns',
            'view_profit' => 'View sales profit and cost',
            'view_warranty' => 'View warranties',
            'manage_warranty' => 'Manage warranties and claims',
        ],
        'collections' => [
            'view' => 'View collections',
            'manage' => 'Manage collection follow-up',
        ],
        'installments' => [
            'manage' => 'Manage installment plans',
        ],
        'purchase' => [
            'view' => 'View purchase invoices and receipts',
            'manage' => 'Create, edit and post purchase invoices',
        ],
        'landed_cost' => [
            'manage' => 'Manage landed cost',
        ],
        'consignment' => [
            'manage' => 'Manage consignment',
        ],
        'warehouse' => [
            'view' => 'View warehouses',
            'manage' => 'Manage warehouses',
        ],
        'stock' => [
            'view' => 'View stock balances and movements',
            'manage' => 'Record and reverse stock movements',
        ],
        'catalog' => [
            'view' => 'View catalog (products, categories, brands)',
            'import' => 'Import products',
            'export' => 'Export catalog',
            'print_labels' => 'Print barcode labels',
            'scale_manage' => 'Manage scale barcode settings',
            'cable_manage' => 'Manage cable rolls',
        ],
        'product' => [
            'view' => 'View products',
            'create' => 'Create products',
            'update' => 'Edit products',
            'archive' => 'Archive products',
        ],
        'category' => [
            'manage' => 'Manage categories',
        ],
        'brand' => [
            'manage' => 'Manage brands',
        ],
        'unit' => [
            'manage' => 'Manage units',
        ],
        'price_list' => [
            'manage' => 'Manage price lists',
        ],
        'price' => [
            'manage' => 'Set product prices',
            'bulk_update' => 'Bulk price updates',
        ],
        'price_history' => [
            'view' => 'View price history',
        ],
        'parties' => [
            'manage' => 'Manage customers and suppliers',
            'export_customer_data' => 'Export customer data on request',
            'anonymize_customer' => 'Anonymize a customer on request',
        ],
        'cash_account' => [
            'view' => 'View cash accounts',
            'view_balances' => 'View cash account balances',
            'view_ledger' => 'View cash account ledger',
            'create_receipt' => 'Create cash receipts',
            'create_payment' => 'Create cash payments',
            'transfer' => 'Transfer between cash accounts',
            'approve_transfer' => 'Approve cash transfers',
            'reverse_payment' => 'Reverse cash payments',
            'reverse_transfer' => 'Reverse internal transfers',
            'reconcile' => 'Reconcile cash accounts',
            'export_statement' => 'Export cash account statements',
            'manage' => 'Manage cash accounts',
        ],
        'cash_session' => [
            'manage' => 'Open, close and hand over cash sessions',
        ],
        'expenses' => [
            'view' => 'View expenses',
            'manage' => 'Manage expenses and recurring expenses',
        ],
        'owner_transactions' => [
            'view' => 'View owner transactions',
            'manage' => 'Record and reverse owner transactions',
        ],
        'cheques' => [
            'view' => 'View cheques',
            'manage' => 'Manage cheques',
        ],
        'custody' => [
            'view' => 'View custody and advances',
            'manage' => 'Manage custody and advances',
        ],
        'day_close' => [
            'view' => 'View day closes',
            'lock' => 'Create and lock day closes',
            'post_backdated' => 'Post backdated entries on a locked day',
        ],
        'bank_statement' => [
            'manage' => 'Import and match bank/wallet statements',
        ],
        'payment_method' => [
            'edit_settings' => 'Edit payment method settings',
        ],
        'fx' => [
            'manage' => 'Manage currencies and exchange rates',
        ],
        'accounting' => [
            'manage' => 'Manage chart of accounts and accounting',
        ],
        'fixed_assets' => [
            'view' => 'View fixed assets',
            'manage' => 'Manage fixed assets and depreciation',
        ],
        'tax' => [
            'manage' => 'Manage tax rates and VAT settings',
        ],
        'reports' => [
            'view' => 'View reports',
        ],
        'hr' => [
            'view' => 'View employees, attendance, leave and payroll',
            'manage' => 'Manage employees, attendance, leave and their money movements',
            'payroll' => 'Create and close payroll runs',
        ],
        'projects' => [
            'manage' => 'Manage projects and BOQ',
        ],
        'business' => [
            'view' => 'View business and branches',
            'update' => 'Edit business details',
            'archive' => 'Archive the business',
            'settings' => [
                'view' => 'View business settings',
                'update' => 'Edit business settings',
            ],
        ],
        'branch' => [
            'view' => 'View branches',
            'create' => 'Create branches',
            'update' => 'Edit branches',
            'archive' => 'Archive branches',
            'settings' => [
                'set' => 'Set branch settings',
            ],
        ],
        'members' => [
            'view' => 'View members',
            'invite' => 'Invite members',
            'manage' => 'Manage members (suspend, reactivate, remove)',
        ],
        'roles' => [
            'view' => 'View roles and permissions',
            'manage' => 'Create, edit and delete custom roles',
        ],
        'audit' => [
            'view' => 'View audit log',
        ],
        'attachments' => [
            'view' => 'View and download attachments',
            'upload' => 'Upload attachments',
            'delete' => 'Delete attachments',
        ],
        'backup' => [
            'view' => 'View backups',
            'manage' => 'Run and manage backups',
        ],
        'support' => [
            'report' => 'File a support report',
            'manage' => 'Manage the support queue',
        ],
    ],
];
