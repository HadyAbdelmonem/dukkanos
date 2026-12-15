<?php

use App\Models\AuditLog;
use App\Modules\Business\Models\ApprovalRequest;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{Business, User, User, CashAccount, ApprovalService} */
function approvalSetup(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    $service = app(ApprovalService::class);

    return [$business, $owner, $manager, $account, $service];
}

it('decides when approval is required by threshold (E2.7)', function () {
    [$business, , , , $service] = approvalSetup();

    expect($service->approvalRequired($business, 'cash_transfer', '100.0000'))->toBeFalse();

    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => 'cash_transfer',
        'threshold_amount' => '1000.0000',
        'maker_checker' => true,
        'enabled' => true,
    ]);

    expect($service->approvalRequired($business, 'cash_transfer', '999.9999'))->toBeFalse()
        ->and($service->approvalRequired($business, 'cash_transfer', '1000.0000'))->toBeTrue()
        ->and($service->approvalRequired($business, 'cash_transfer', '5000.0000'))->toBeTrue();

    // A null threshold means approval is always required.
    ApprovalRule::query()->where('business_id', $business->getKey())->update(['threshold_amount' => null]);

    expect($service->approvalRequired($business, 'cash_transfer', '0.0001'))->toBeTrue();

    // A disabled rule never requires approval.
    ApprovalRule::query()->where('business_id', $business->getKey())->update(['enabled' => false]);

    expect($service->approvalRequired($business, 'cash_transfer', '99999.0000'))->toBeFalse();
});

it('requests, approves and audits with reason and timestamp (E2.7)', function () {
    [$business, $owner, $manager, $account, $service] = approvalSetup();

    ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => 'cash_transfer',
        'threshold_amount' => '1000.0000',
        'maker_checker' => true,
        'enabled' => true,
    ]);

    $request = $service->requestApproval($business, $owner, 'cash_transfer', $account, '5000.0000');

    expect($request->status)->toBe(ApprovalRequest::STATUS_PENDING)
        ->and($request->maker_user_id)->toBe($owner->getKey())
        ->and(AuditLog::query()->where('action', 'approval.requested')->where('business_id', $business->getKey())->exists())->toBeTrue();

    $decided = $service->decide($request, $manager, ApprovalRequest::STATUS_APPROVED, 'Verified against the bank statement.', 'cash_account.approve_transfer');

    expect($decided->status)->toBe(ApprovalRequest::STATUS_APPROVED)
        ->and($decided->checker_user_id)->toBe($manager->getKey())
        ->and($decided->reason)->toBe('Verified against the bank statement.')
        ->and($decided->decided_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'approval.approved')->where('business_id', $business->getKey())->exists())->toBeTrue();

    // A decided request cannot be decided again.
    expect(fn () => $service->decide($request->fresh(), $manager, ApprovalRequest::STATUS_REJECTED, 'Changed my mind.', 'cash_account.approve_transfer'))
        ->toThrow(ValidationException::class);
});

it('refuses self-approval when maker-checker is on, allows it when off', function () {
    [$business, $owner, $manager, $account, $service] = approvalSetup();

    $rule = ApprovalRule::create([
        'business_id' => $business->getKey(),
        'action' => 'cash_transfer',
        'threshold_amount' => null,
        'maker_checker' => true,
        'enabled' => true,
    ]);

    $request = $service->requestApproval($business, $owner, 'cash_transfer', $account, '5000.0000');

    expect(fn () => $service->decide($request, $owner, ApprovalRequest::STATUS_APPROVED, 'I approve my own.', 'cash_account.approve_transfer'))
        ->toThrow(ValidationException::class);

    $rule->update(['maker_checker' => false]);

    $decided = $service->decide($request->fresh(), $owner, ApprovalRequest::STATUS_APPROVED, 'Maker-checker off for this rule.', 'cash_account.approve_transfer');

    expect($decided->status)->toBe(ApprovalRequest::STATUS_APPROVED);
});

it('refuses a checker without the approval permission and a missing reason', function () {
    [$business, $owner, , $account, $service] = approvalSetup();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER, cashAccountId: $account->getKey());

    $request = $service->requestApproval($business, $owner, 'cash_transfer', $account, '5000.0000');

    expect(fn () => $service->decide($request, $cashier, ApprovalRequest::STATUS_APPROVED, 'Looks fine.', 'cash_account.approve_transfer'))
        ->toThrow(ValidationException::class);

    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);

    expect(fn () => $service->decide($request, $manager, ApprovalRequest::STATUS_APPROVED, '   ', 'cash_account.approve_transfer'))
        ->toThrow(ValidationException::class);
});

it('rejects with a reason and an audit row', function () {
    [$business, $owner, $manager, $account, $service] = approvalSetup();

    $request = $service->requestApproval($business, $owner, 'cash_transfer', $account, '5000.0000');

    $decided = $service->decide($request, $manager, ApprovalRequest::STATUS_REJECTED, 'Destination account is frozen.', 'cash_account.approve_transfer');

    expect($decided->status)->toBe(ApprovalRequest::STATUS_REJECTED)
        ->and($decided->reason)->toBe('Destination account is frozen.')
        ->and(AuditLog::query()->where('action', 'approval.rejected')->where('business_id', $business->getKey())->exists())->toBeTrue();
});
