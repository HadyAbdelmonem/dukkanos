<?php

declare(strict_types=1);

return [
    'title' => 'Import opening balances',
    'intro' => 'Upload a CSV file with three columns: account code, side (debit/credit), and amount. We will show a preview before posting, and the difference goes to opening-balance equity so the entry balances.',
    'columns' => 'Columns: gl_account_code, side, amount',
    'posted_at' => 'Posting date',
    'upload' => 'Upload and preview',
    'preview_title' => 'Import preview',
    'preview_intro' => 'Review the rows before posting. Nothing is posted until you press "Confirm posting".',
    'confirm' => 'Confirm posting',
    'side' => 'Side',
    'amount' => 'Amount',
    'debit_total' => 'Total debits',
    'credit_total' => 'Total credits',
    'plug' => 'Opening-balance equity difference',
    'existing_warning' => 'Opening balances were already posted (:number). A new import will conflict if the figures differ.',
    'unreadable' => 'The file could not be read.',
    'empty_file' => 'The file is empty or has no rows.',
    'bad_header' => 'The first row must be: gl_account_code,side,amount.',
    'row_columns' => 'Each row must have 3 columns.',
    'account_not_found' => 'Account :code does not exist or is not active in the chart of accounts.',
    'bad_side' => 'The side must be debit or credit.',
    'bad_amount' => 'The amount must be a positive number with at most 4 decimal places.',
    'too_many_rows' => 'The file has more than :max rows — split it into smaller files.',
    'token_invalid' => 'The preview has expired — upload the file again.',
    'download_template' => 'Download CSV template',
    'back_to_manual' => 'Back to manual entry',
    'cancel' => 'Cancel and go back',
];
