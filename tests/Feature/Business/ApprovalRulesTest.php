<?php

use App\Models\AuditLog;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;

uses(RefreshDatabase::class);

it('shows the six actions with defaults and saves a threshold (E2.7)', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    get("/businesses/{$business->getKey()}/approval-rules")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/ApprovalRules/Index')
            ->has('rules', 6)
            ->where('rules.0.action', 'cash_transfer')
            ->where('rules.1.action', 'cash_payout')
            ->where('rules.2.action', 'payment_reversal')
            ->where('rules.3.action', 'adjustment')
            ->where('rules.4.action', 'stock_transfer')
            ->where('rules.5.action', 'purchase_order'));

    patch("/businesses/{$business->getKey()}/approval-rules", [
        'action' => 'cash_transfer',
        'threshold_amount' => '5000',
        'maker_checker' => true,
        'enabled' => true,
    ])->assertRedirect("/businesses/{$business->getKey()}/approval-rules");

    $rule = ApprovalRule::query()->where('business_id', $business->getKey())->where('action', 'cash_transfer')->firstOrFail();

    // sqlite returns the decimal as int 5000, MySQL as the string
    // "5000.0000" — compare numerically.
    expect((float) $rule->threshold_amount)->toBe(5000.0)
        ->and($rule->maker_checker)->toBeTrue()
        ->and($rule->enabled)->toBeTrue();

    $audit = AuditLog::query()->where('action', 'approval_rules.updated')->where('business_id', $business->getKey())->firstOrFail();

    expect($audit->changes['threshold_amount']['new'])->toBe('5000');
});

it('validates the rule input', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    patch("/businesses/{$business->getKey()}/approval-rules", [
        'action' => 'not-an-action',
        'threshold_amount' => '100',
    ])->assertSessionHasErrors('action');

    patch("/businesses/{$business->getKey()}/approval-rules", [
        'action' => 'cash_transfer',
        'threshold_amount' => '-5',
    ])->assertSessionHasErrors('threshold_amount');
});

it('lets the manager change rules (manager has every permission)', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($manager);

    // Manager has every permission (owner instruction 2026-12-09).
    patch("/businesses/{$business->getKey()}/approval-rules", [
        'action' => 'cash_transfer',
        'threshold_amount' => '5000',
    ])->assertRedirect();

    get("/businesses/{$business->getKey()}/approval-rules")->assertOk();
});
