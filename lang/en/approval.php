<?php

declare(strict_types=1);

return [
    'title' => 'Approval rules',
    'rules_updated' => 'Approval rules saved.',
    'action' => 'Action',
    'actions' => [
        'cash_transfer' => 'Cash transfer between accounts',
        'cash_payout' => 'Large cash payout',
        'payment_reversal' => 'Payment reversal',
        'stock_transfer' => 'Stock transfer between warehouses',
        'purchase_order' => 'Purchase order',
        'adjustment' => 'Adjustment',
    ],
    'threshold_amount' => 'Approval threshold (leave empty to always require approval)',
    'maker_checker' => 'Approver must differ from the maker',
    'enabled' => 'Enabled',
    'save' => 'Save',
    'already_decided' => 'This request has already been decided.',
    'reason_required' => 'A reason is required.',
    'invalid_decision' => 'Invalid decision.',
    'not_authorized' => 'You do not have permission to approve this action.',
    'self_approval' => 'You cannot approve an action you created yourself when the maker-checker rule is on.',
    'no_rules' => 'No approval rules yet.',
];
