<?php

use App\Modules\Business\Models\Branch;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withSession;

uses(RefreshDatabase::class);

it('creates a branch under an owned business', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    post("/businesses/{$business->getKey()}/branches", [
        'name_ar' => 'الفرع الرئيسي',
        'name_en' => 'Main Branch',
    ])->assertRedirect();

    /** @var Branch $branch */
    $branch = Branch::firstOrFail();

    expect($branch->business_id)->toBe($business->getKey())
        ->and($branch->name_ar)->toBe('الفرع الرئيسي')
        ->and($branch->name_en)->toBe('Main Branch')
        ->and($branch->status)->toBe(Branch::STATUS_ACTIVE)
        ->and($branch->effectiveTimezone())->toBe('Africa/Cairo');

    assertDatabaseHas('audit_logs', [
        'action' => 'branch.created',
        'auditable_type' => Branch::class,
        'auditable_id' => $branch->getKey(),
        'user_id' => $user->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('requires both branch names', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);

    post("/businesses/{$business->getKey()}/branches", ['name_ar' => 'x'])
        ->assertSessionHasErrors('name_en');

    post("/businesses/{$business->getKey()}/branches", ['name_en' => 'x'])
        ->assertSessionHasErrors('name_ar');

    assertDatabaseMissing('branches', ['name_ar' => 'x']);
});

it('updates a branch and audits before/after', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey(), 'name_ar' => 'قديم']);

    patch("/businesses/{$business->getKey()}/branches/{$branch->getKey()}", [
        'name_ar' => 'جديد',
        'name_en' => 'New',
    ])->assertRedirect();

    $branch->refresh();

    expect($branch->name_ar)->toBe('جديد')
        ->and($branch->name_en)->toBe('New');

    assertDatabaseHas('audit_logs', [
        'action' => 'branch.updated',
        'auditable_type' => Branch::class,
        'auditable_id' => $branch->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

it('archives a branch when another active branch remains', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch1 = createBranch(['business_id' => $business->getKey()]);
    createBranch(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/branches/{$branch1->getKey()}/archive")
        ->assertRedirect();

    expect($branch1->fresh()->status)->toBe(Branch::STATUS_ARCHIVED);

    assertDatabaseHas('audit_logs', [
        'action' => 'branch.archived',
        'auditable_type' => Branch::class,
        'auditable_id' => $branch1->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

it('unarchives a branch (archive round trip)', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch1 = createBranch(['business_id' => $business->getKey()]);
    createBranch(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/branches/{$branch1->getKey()}/archive")
        ->assertRedirect();
    expect($branch1->fresh()->status)->toBe(Branch::STATUS_ARCHIVED);

    post("/businesses/{$business->getKey()}/branches/{$branch1->getKey()}/unarchive")
        ->assertRedirect("/businesses/{$business->getKey()}/branches/{$branch1->getKey()}");

    expect($branch1->fresh()->status)->toBe(Branch::STATUS_ACTIVE);

    assertDatabaseHas('audit_logs', [
        'action' => 'branch.unarchived',
        'auditable_type' => Branch::class,
        'auditable_id' => $branch1->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

it('refuses to archive the last active branch of an active business', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/branches/{$branch->getKey()}/archive")
        ->assertSessionHasErrors('branch');

    expect($branch->fresh()->status)->toBe(Branch::STATUS_ACTIVE);
});

it('sets a timezone override and the effective timezone follows it', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    post("/businesses/{$business->getKey()}/branches/{$branch->getKey()}/settings", [
        'setting_key' => 'timezone',
        'setting_value' => 'Europe/London',
    ])->assertRedirect();

    expect($branch->fresh()->effectiveTimezone())->toBe('Europe/London');

    assertDatabaseHas('audit_logs', [
        'action' => 'branch.setting_set',
        'user_id' => $user->getKey(),
        'business_id' => $business->getKey(),
    ]);
});

it('upserts a branch setting instead of duplicating it', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    $url = "/businesses/{$business->getKey()}/branches/{$branch->getKey()}/settings";

    post($url, ['setting_key' => 'timezone', 'setting_value' => 'Europe/London'])->assertRedirect();
    post($url, ['setting_key' => 'timezone', 'setting_value' => 'Asia/Dubai'])->assertRedirect();

    assertDatabaseCount('branch_settings', 1);
    expect($branch->fresh()->effectiveTimezone())->toBe('Asia/Dubai');
});

it('rejects unknown setting keys and invalid timezone values', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    $url = "/businesses/{$business->getKey()}/branches/{$branch->getKey()}/settings";

    post($url, ['setting_key' => 'printer', 'setting_value' => 'x'])
        ->assertSessionHasErrors('setting_key');

    post($url, ['setting_key' => 'timezone', 'setting_value' => 'Not/AZone'])
        ->assertSessionHasErrors('setting_value');

    assertDatabaseCount('branch_settings', 0);
});

it('shows a branch with its settings and the timezone override form', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $branch = createBranch(['business_id' => $business->getKey()]);

    get("/businesses/{$business->getKey()}/branches/{$branch->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Branch/Show')
            ->where('branch.id', $branch->getKey())
            ->where('branch.effective_timezone', 'Africa/Cairo')
            ->where('allowedKeys', ['timezone']));
});

it('rejects a document sequence for a nonexistent business (FK)', function () {
    // The F2.3 foreign key on document_sequences: the insert must fail,
    // not silently create an orphan sequence.
    expect(fn () => app(DocumentNumberService::class)->next(999_999, null, 'sales_invoice'))
        ->toThrow(QueryException::class);
});

it('keeps branch archive and refusal behavior correct with real routes', function (int $attempt) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    withSession(['locale' => 'ar']);
    $branch = createBranch(['business_id' => $business->id]);
    $url = "/businesses/{$business->id}/branches/{$branch->id}";
    get($url)->assertInertia(fn ($page) => $page->where('canArchiveBranch', true));
    post($url.'/archive')->assertSessionHasErrors('branch');
    expect($branch->fresh()->status)->toBe(Branch::STATUS_ACTIVE);
    createBranch(['business_id' => $business->id]);
    post($url.'/archive')->assertRedirect();
    expect($branch->fresh()->status)->toBe(Branch::STATUS_ARCHIVED);
    get($url)->assertInertia(fn ($page) => $page->where('canUnarchiveBranch', true));
    post($url.'/unarchive')->assertRedirect();
    expect($branch->fresh()->status)->toBe(Branch::STATUS_ACTIVE);
})->with([1, 2, 3, 4, 5]);

it('returns localized branch errors to the accessible inline form', function (int $attempt) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    withSession(['locale' => 'ar']);
    $response = postJson("/businesses/{$business->id}/branches", []);
    $response->assertUnprocessable()->assertJsonValidationErrors(['name_ar', 'name_en']);
    expect($response->json('errors.name_ar.0'))->toContain(trans('business.name_ar'))
        ->and($response->json('errors.name_en.0'))->toContain(trans('business.name_en'));
})->with([1, 2, 3, 4, 5]);
