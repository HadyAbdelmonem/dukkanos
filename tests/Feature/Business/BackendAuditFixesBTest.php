<?php

declare(strict_types=1);

use App\Modules\Business\Actions\ChargeStockShortageAction;
use App\Modules\Business\Actions\CreateCashAccountAction;
use App\Modules\Business\Actions\IssueAdvanceAction;
use App\Modules\Business\Actions\IssueCustodyAction;
use App\Modules\Business\Actions\SubmitCashSessionCloseAction;
use App\Modules\Business\Actions\SubmitCashSessionHandoverAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Requests\RecordActualsRequest;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: User} business, owner, suspended member */
function auditBSetup(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $suspended = User::factory()->create();
    BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $suspended->getKey(),
        'status' => BusinessMember::STATUS_SUSPENDED,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);

    return [$business, $owner, $suspended];
}

it('404s non-numeric route ids instead of 500ing, and keeps slug params routable', function (): void {
    [$business] = auditBSetup();
    $id = $business->getKey();

    get('/businesses/abc')->assertNotFound();
    get("/businesses/{$id}/products/abc")->assertNotFound();
    get("/businesses/{$id}/roles/abc/edit")->assertNotFound();
    get("/businesses/{$id}/accounting/periods/abc/close")->assertNotFound();
    get("/businesses/{$id}/cash-accounts/1/sessions/abc")->assertNotFound();
    get("/businesses/{$id}/hr/payroll/abc/payslips/xyz")->assertNotFound();

    // Slug/string parameters still match their routes (the
    // overloaded names included: report slug, mapping role,
    // VAT period, alert rule key, auth session id).
    foreach ([
        ['GET', "/businesses/{$id}/reports/trial_balance"],
        ['PATCH', "/businesses/{$id}/accounting/mappings/cash"],
        ['GET', "/businesses/{$id}/vat-returns/2026-01"],
        ['PATCH', "/businesses/{$id}/alerts/rules/low_stock"],
        ['DELETE', '/sessions/some-session-id'],
        ['POST', "/businesses/{$id}/hr/leaves/1/approve"],
        ['POST', "/businesses/{$id}/bulk-prices/some-batch/undo"],
        ['GET', "/businesses/{$id}/parties/customer/aging"],
    ] as [$method, $uri]) {
        $route = Route::getRoutes()->match(Request::create($uri, $method));
        expect($route)->not->toBeNull();
    }
});

it('ignores invalid or array query params on party statements, aging, cash accounts and the item card', function (): void {
    [$business] = auditBSetup();
    $id = $business->getKey();
    $customer = Customer::factory()->create(['business_id' => $id]);
    $product = Product::factory()->create(['business_id' => $id]);

    get("/businesses/{$id}/parties/customer/{$customer->getKey()}/statement?from=garbage&to[]=2026-01-01")
        ->assertOk();
    get("/businesses/{$id}/parties/customer/aging?as_of[]=2026-01-01&q[]=x&page[]=2")
        ->assertOk();
    get("/businesses/{$id}/cash-accounts?date_from[]=2026-01-01&date_to=garbage&q[]=x&type[]=cashbox&status[]=active")
        ->assertOk();
    get("/businesses/{$id}/inventory/item-card/{$product->getKey()}?from[]=2026-01-01&to=garbage&movement_type[]=sale_issue&warehouse_id[]=1")
        ->assertOk();
    get("/businesses/{$id}/inventory/item-card/{$product->getKey()}?from=garbage&movement_type=not_a_type")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('from', null)
            ->where('movementType', null));
});

it('refuses suspended members for custody, advances, shortage charges, cash-account assignment and handover', function (): void {
    [$business, $owner, $suspended] = auditBSetup();

    $business->settings()->update(['shortage_policy' => BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE]);

    $attempts = [
        fn () => app(IssueCustodyAction::class)($business, [
            'employee_id' => $suspended->getKey(), 'cash_account_id' => 1,
            'amount' => '100.0000', 'issued_date' => now()->toDateString(),
        ], $owner),
        fn () => app(IssueAdvanceAction::class)($business, [
            'employee_id' => $suspended->getKey(), 'cash_account_id' => 1,
            'amount' => '100.0000', 'issued_date' => now()->toDateString(),
            'installments' => [['due_date' => now()->toDateString(), 'amount' => '100.0000']],
        ], $owner),
        fn () => app(ChargeStockShortageAction::class)($business, [
            'employee_id' => $suspended->getKey(), 'stock_count_line_id' => 1,
            'amount' => '100.0000', 'reason' => 'x', 'approval' => null,
        ], $owner),
        fn () => app(CreateCashAccountAction::class)($business, [
            'name_ar' => 'خزينة', 'name_en' => 'Cashbox', 'type' => CashAccount::TYPE_CASHBOX,
        ], [$suspended->getKey()], $owner),
    ];

    foreach ($attempts as $attempt) {
        try {
            $attempt();
            throw new RuntimeException('Expected a ValidationException for the suspended member.');
        } catch (ValidationException $e) {
            expect($e->errors())->not->toBeEmpty();
        }
    }

    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $session = CashSession::create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $account->getKey(),
        'session_number' => 'SES-TEST-1',
        'opened_by' => $owner->getKey(),
        'current_holder_id' => $owner->getKey(),
        'opened_at' => now(),
        'float_amount' => '0.0000',
        'opening_balance' => '0.0000',
        'status' => CashSession::STATUS_OPEN,
    ]);

    try {
        app(SubmitCashSessionHandoverAction::class)($business, $session, $suspended, '0.0000', $owner);
        throw new RuntimeException('Expected a ValidationException for the suspended incoming holder.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('incoming_user_id');
    }

    // The custody issuing dropdown no longer offers suspended members.
    get("/businesses/{$business->getKey()}/custody")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where(
            'employees',
            fn (mixed $employees) => collect(is_iterable($employees) ? $employees : [])
                ->map(fn (mixed $employee) => (int) (is_array($employee) ? ($employee['id'] ?? 0) : 0))
                ->doesntContain((int) $suspended->getKey()),
        ));
});

it('does not 500 when the business has no settings row', function (): void {
    [$business, $owner, $suspended] = auditBSetup();
    $business->settings()->delete();
    $business->unsetRelation('settings');

    // Shortage charge: missing settings = the business_loss
    // default, so the policy refusal (a validation error).
    try {
        app(ChargeStockShortageAction::class)($business, [
            'employee_id' => $owner->getKey(), 'stock_count_line_id' => 1,
            'amount' => '100.0000', 'reason' => 'x', 'approval' => null,
        ], $owner);
        throw new RuntimeException('Expected the shortage-policy ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('stock_count_line_id');
    }

    // Custody/advance limits: missing settings = no limit, so the
    // suspended-member refusal fires first, not an Error.
    try {
        app(IssueCustodyAction::class)($business, [
            'employee_id' => $suspended->getKey(), 'cash_account_id' => 1,
            'amount' => '100.0000', 'issued_date' => now()->toDateString(),
        ], $owner);
        throw new RuntimeException('Expected the suspended-member ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('employee_id');
    }

    // Cash-session close: missing settings = blind close off.
    $account = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $session = CashSession::create([
        'business_id' => $business->getKey(),
        'cash_account_id' => $account->getKey(),
        'session_number' => 'SES-TEST-2',
        'opened_by' => $owner->getKey(),
        'current_holder_id' => $owner->getKey(),
        'opened_at' => now(),
        'float_amount' => '0.0000',
        'opening_balance' => '0.0000',
        'status' => CashSession::STATUS_OPEN,
    ]);

    $closed = app(SubmitCashSessionCloseAction::class)($business, $session, ['counted_closing' => '0.0000'], $owner);
    expect($closed->close_mode)->toBe(CashSession::CLOSE_STANDARD);

    // The session page (blind flag) renders without settings.
    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions/{$session->getKey()}")
        ->assertOk();
});

it('rejects a negative actual_close in RecordActualsRequest', function (): void {
    $rules = (new RecordActualsRequest)->rules();

    $negative = Validator::make(
        ['actuals' => [['cash_account_id' => 1, 'actual_close' => '-5']]],
        $rules,
    );
    expect($negative->fails())->toBeTrue()
        ->and($negative->errors()->has('actuals.0.actual_close'))->toBeTrue();

    $valid = Validator::make(
        ['actuals' => [['cash_account_id' => 1, 'actual_close' => '0'], ['cash_account_id' => 2, 'actual_close' => null]]],
        $rules,
    );
    expect($valid->passes())->toBeTrue();
});
