<?php

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
|--------------------------------------------------------------------------
| F1.5 test helpers
|--------------------------------------------------------------------------
|
| `businessId()` returns the id of a real business (F2.3): the
| `businesses` table exists now, and `document_sequences` has a foreign
| key to it, so a stand-in integer no longer works. `createBusiness()` /
| `createBranch()` build real tenants; `createUser()` / `actingAsUser()`
| build the actor for permission and audit tests. These helpers need
| the application booted, so they are for Feature tests only.
|
*/

function businessId(): int
{
    return createBusiness()->getKey();
}

/** @param array<string, mixed> $attributes */
function createBusiness(array $attributes = []): Business
{
    return Business::factory()->create($attributes);
}

/**
 * Create a business owned by $owner (F2.4): the business row, its
 * template roles (via the factory), and the owner's active member
 * row holding the Owner role. The factory alone creates no member
 * — access comes from membership, not from a column.
 *
 * @param  array<string, mixed>  $attributes
 */
function createBusinessFor(User $owner, array $attributes = []): Business
{
    $business = Business::factory()->create($attributes);

    $member = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);

    $ownerRole = app(PermissionService::class)->ownerRole($business);

    if ($ownerRole !== null) {
        MemberRole::create([
            'business_member_id' => $member->getKey(),
            'role_id' => $ownerRole->getKey(),
        ]);
    }

    return $business;
}

/**
 * Give $user a role in $business (F2.4): an active member row +
 * the assignment, optionally scoped to one branch / warehouse /
 * cash account. Returns the member row.
 */
function addMemberWithRole(
    User $user,
    Business $business,
    string $template,
    ?int $branchId = null,
    ?int $warehouseId = null,
    ?int $cashAccountId = null,
): BusinessMember {
    $member = BusinessMember::create([
        'business_id' => $business->getKey(),
        'user_id' => $user->getKey(),
        'status' => BusinessMember::STATUS_ACTIVE,
        'invited_at' => now(),
        'joined_at' => now(),
    ]);

    $role = $business->roles()->where('template', $template)->firstOrFail();

    MemberRole::create([
        'business_member_id' => $member->getKey(),
        'role_id' => $role->getKey(),
        'branch_id' => $branchId,
        'warehouse_id' => $warehouseId,
        'cash_account_id' => $cashAccountId,
    ]);

    return $member;
}

/** @param array<string, mixed> $attributes */
function createBranch(array $attributes = []): Branch
{
    return Branch::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function createUser(array $attributes = []): User
{
    return User::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function actingAsUser(array $attributes = []): User
{
    $user = createUser($attributes);

    actingAs($user);

    return $user;
}

/**
 * Act as a 2FA-satisfied owner (F2.4). Business routes sit behind
 * the `two-factor` middleware, and an owner without 2FA is
 * redirected to enrollment (ADR-003) — so a business test whose
 * actor owns a business must satisfy 2FA first. This enrolls 2FA
 * for the user via the service and LEAVES the challenge flag set
 * in the test app's session store (the opposite of the F2.2
 * `enableTwoFactorFor` helper, which forgets it so the challenge
 * flow can be tested). Non-owner actors do not need this:
 * the middleware lets them through without 2FA.
 *
 * @param  array<string, mixed>  $attributes
 */
function actingAsOwner(array $attributes = []): User
{
    $user = createUser($attributes);

    $service = app(TwoFactorService::class);
    $service->beginEnrollment($user);
    $service->confirmEnrollment($user->fresh(), $service->currentCode($user->fresh()));

    // Re-fetch: confirmEnrollment writes to the database (and to a
    // fresh model), but the $user object still carries the pre-2FA
    // attributes — the guard would hold a stale user whose
    // `two_factor_confirmed_at` is null, and the middleware would
    // redirect the owner to enrollment on every request.
    /** @var User $user */
    $user = $user->fresh();

    actingAs($user);

    return $user;
}

/**
 * Act as a 2FA-satisfied user with NO business (F2.8). The wizard
 * creates the business, so its actor starts business-less — but
 * step 1 makes them an owner, and the `two-factor` middleware
 * would redirect them to enrollment on step 2. Enrolling up front
 * lets the full flow run uninterrupted; the resume-after-enrollment
 * case is tested separately with a plain user.
 *
 * @param  array<string, mixed>  $attributes
 */
function actingAs2faUser(array $attributes = []): User
{
    $user = createUser($attributes);

    $service = app(TwoFactorService::class);
    $service->beginEnrollment($user);
    $service->confirmEnrollment($user->fresh(), $service->currentCode($user->fresh()));

    /** @var User $user */
    $user = $user->fresh();

    actingAs($user);

    return $user;
}

/**
 * The permission-check seam (F2.4). Moved here from
 * PermissionServiceTest so every test file can call it — a
 * helper defined in one test file is only loaded when that
 * file runs.
 */
function permissionService(): PermissionService
{
    return app(PermissionService::class);
}

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests use the Laravel TestCase (with the application booted).
| Unit tests use Pest's default PHPUnit TestCase.
|
| The helpers below are Pest's typed global functions (Pest\Laravel\...):
| they are used instead of `$this->...` inside closures, because PHPStan
| cannot see the runtime `$this` binding of Pest closures.
|
*/

uses()->in('Unit');

/*
|--------------------------------------------------------------------------
| Feature tests
|--------------------------------------------------------------------------
|
| Feature tests render Inertia pages without a Vite manifest: the manifest
| is a build artifact, not a test dependency.
|
*/

uses(TestCase::class)
    ->beforeEach(fn () => withoutVite())
    ->in('Feature');
