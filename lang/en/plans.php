<?php

declare(strict_types=1);

return [
    'title' => 'Plans',
    'subtitle' => 'Each plan\'s limits and monthly price. You type the numbers here; the app never computes or collects them.',

    'name' => 'Plan name',
    'max_branches' => 'Branches',
    'max_branches_hint' => 'Display only: the branch count is not enforced on a shop yet, and the plan limits employees only.',
    'max_employees' => 'Employees',
    'max_employees_hint' => 'Employees other than the owner.',
    'monthly_price' => 'Monthly price (EGP)',
    'sort_order' => 'Order',
    'price_unset' => 'Not set',
    'unlimited' => 'No limit',
    'per_month' => 'per month',
    'active' => 'Active',
    'inactive' => 'Paused',
    'shops_count' => 'Shops',
    'empty' => 'No plans yet.',

    'add_plan' => 'Add a plan',
    'create' => 'Create plan',
    'save' => 'Save',
    'created' => 'Plan created.',
    'saved' => 'Plan saved.',

    'plan' => 'Plan',
    'no_plan' => 'No plan (no limits)',
    'shop_plan' => 'Shop plan',
    'shop_plan_hint' => 'Changing the plan never removes or blocks an existing member; the limit applies to new invitations only.',
    'shop_plan_saved' => 'Shop plan updated.',
    'shop_plan_cleared' => 'Shop plan cleared: no limits.',

    'employees_used' => 'Employees: :used of :limit (owner not counted)',
    'employees_unlimited' => 'Employees: :used (no limit)',
    'branches_used' => 'Branches: :used of :limit',
    'branches_unlimited' => 'Branches: :used (no limit)',

    'employee_limit_reached' => 'The «:plan» plan allows :limit employees other than the owner, and the shop has reached that limit. To add more, change the shop\'s plan in the platform console.',
];
