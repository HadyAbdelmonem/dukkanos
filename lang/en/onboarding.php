<?php

declare(strict_types=1);

return [
    'setup_title' => 'Setup checklist',
    'setup_intro' => 'Complete these steps before real work starts. Every step is computed from your actual data — not stored checkmarks.',
    'setup_done' => ':done of :total done',
    'setup_complete' => 'Setup is complete — you can start working.',
    'step_done' => 'Done',
    'step_pending' => 'Pending',
    'step_go' => 'Complete this step',
    'steps' => [
        'chart' => 'Chart of accounts is ready',
        'branch' => 'At least one branch exists',
        'warehouse' => 'At least one warehouse exists',
        'cash_account' => 'At least one cash account exists',
        'product' => 'At least one product exists',
        'price' => 'At least one price exists',
        'tax_rate' => 'At least one tax rate exists',
        'customer' => 'At least one customer besides the walk-in',
    ],
    'sandbox_banner' => 'Training mode — this is demo data and will never appear in a real report.',
    'sandbox_badge' => 'Training',
    'create_sandbox' => 'Create a training business',
    'create_sandbox_hint' => 'A business fully separate from your real data, safe to train on.',
    'seed_demo' => 'Fill with demo data',
    'seed_demo_hint' => 'Adds products, customers, a posted sale and a draft, so you can train on everything. Runs once only, and only on a training business.',
    'demo_seeded' => 'Demo data has been filled in.',
    'demo_live_refused' => 'Demo data cannot be filled into a real business.',
    'demo_already_seeded' => 'This business already has demo data.',
    'help_link' => 'Help',
    'pos_hint' => 'New here? Read the user manual before your first sale.',
    'dashboard_hint' => 'This is the dashboard — start from the setup checklist if setup is not complete yet.',
];
