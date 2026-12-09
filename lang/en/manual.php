<?php

declare(strict_types=1);

return [
    'title' => 'User manual',
    'search' => 'Search the manual…',
    'no_results' => 'No sections match your search.',
    'intro' => 'This manual explains how to use DukkanOS day to day: selling, invoicing, inventory, and reports. All amounts are in Egyptian pounds, and all dates are in Cairo time.',
    'sections' => [
        'start' => [
            'title' => 'Getting started',
            'body' => 'After signing in you will find the setup checklist: chart of accounts, branch, warehouse, cash account, products, prices, tax, and customers. Complete it in order, then start selling. To train first, create a training business from the businesses page and fill it with demo data.',
        ],
        'pos' => [
            'title' => 'Point of sale',
            'body' => 'Search by name or barcode and add items to the cart. Saving (F4) stores the cart as a draft, and opening payment (F9) asks for the payment methods and amounts. A sale is not recorded until the server confirms it — if the network drops while sending, press "Retry" with the same key and the sale will not be posted twice.',
        ],
        'invoices' => [
            'title' => 'Invoices and sales',
            'body' => 'An invoice starts as a draft, is posted when paid, and is never deleted after posting — cancellation is done with a reversal entry. Returns are recorded from the invoice itself and appear in reports as returns, not as deletions.',
        ],
        'payments' => [
            'title' => 'Payments and collections',
            'body' => 'Every payment is recorded on a specific cash account with a specific payment method, and allocated to the invoices due. Cheques are received, deposited, and bounced under their own rules, and overdue collections appear in the collections list by days overdue.',
        ],
        'inventory' => [
            'title' => 'Inventory',
            'body' => 'Stock is received when a purchase invoice is posted and deducted when a sales invoice is posted. Cost is a moving weighted average. A stock count is compared with the book balance, and any variance is reviewed — never adjusted automatically.',
        ],
        'reports' => [
            'title' => 'Reports',
            'body' => 'Reports are built on posted journals only. The cash-vs-accrual sales report explains the difference between what was sold and what was collected. The trial balance, income statement, and cash flow are computed from the journals, and the day close freezes the day’s figures.',
        ],
        'settings' => [
            'title' => 'Settings and permissions',
            'body' => 'Only the owner changes sensitive settings. Every user has a role that decides what they see and do: the cashier sells only, the warehouse keeper manages stock only, and the accountant sees journals and reports. Enable two-factor authentication on the owner account.',
        ],
        'backup' => [
            'title' => 'Backups and network outages',
            'body' => 'Data is backed up hourly to an external, encrypted location. When the network drops, a red strip appears at the top of the page: a cart saved as a draft is not lost, and retrying is safe. For a long outage, use the mobile hotspot from your phone.',
        ],
    ],
];
