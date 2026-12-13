<?php

use App\Modules\Business\Support\AuditDiff;

it('returns no rows for null or empty changes', function () {
    expect(AuditDiff::rows(null))->toBe([])
        ->and(AuditDiff::rows([]))->toBe([]);
});

it('renders old/new pairs as change rows', function () {
    $rows = AuditDiff::rows([
        'currency' => ['old' => 'EGP', 'new' => 'USD'],
        'timezone' => ['old' => 'Africa/Cairo', 'new' => 'Africa/Cairo'],
    ]);

    expect($rows)->toBe([
        ['field' => 'currency', 'field_label' => 'Currency', 'old' => 'EGP', 'new' => 'USD', 'changed' => true],
        ['field' => 'timezone', 'field_label' => 'Timezone', 'old' => 'Africa/Cairo', 'new' => 'Africa/Cairo', 'changed' => false],
    ]);
});

it('renders plain values as context rows', function () {
    $rows = AuditDiff::rows([
        'email' => 'cashier@example.com',
        'role' => 'Cashier',
    ]);

    expect($rows)->toBe([
        ['field' => 'email', 'field_label' => 'Email', 'old' => '', 'new' => 'cashier@example.com', 'changed' => false],
        ['field' => 'role', 'field_label' => 'Role', 'old' => '', 'new' => 'Cashier', 'changed' => false],
    ]);
});

it('scalarises nulls, booleans, and arrays to plain strings', function () {
    $rows = AuditDiff::rows([
        'approval_threshold_amount' => ['old' => null, 'new' => '1000.5000'],
        'negative_stock_allowed' => ['old' => false, 'new' => true],
        'permissions' => ['business.view', 'branch.view'],
    ]);

    expect($rows)->toBe([
        ['field' => 'approval_threshold_amount', 'field_label' => 'Approval threshold amount', 'old' => '—', 'new' => '1000.5000', 'changed' => true],
        ['field' => 'negative_stock_allowed', 'field_label' => 'Negative stock allowed', 'old' => 'No', 'new' => 'Yes', 'changed' => true],
        ['field' => 'permissions', 'field_label' => 'Permissions', 'old' => '', 'new' => 'business.view, branch.view', 'changed' => false],
    ]);
});

it('keeps markup in values as data, never as structure', function () {
    // The formatter must not strip or interpret markup: the
    // viewer renders these strings as TEXT (escaped), so the
    // payload has to survive intact to the template.
    $rows = AuditDiff::rows([
        'name' => ['old' => 'Shop', 'new' => '<script>alert("xss")</script>'],
    ]);

    expect($rows[0]['new'])->toBe('<script>alert("xss")</script>');
});
