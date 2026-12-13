<?php

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Models\Unit;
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
function createCategory(array $attributes = []): Category
{
    return Category::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function createBrand(array $attributes = []): Brand
{
    return Brand::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function createProduct(array $attributes = []): Product
{
    return Product::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function createUnit(array $attributes = []): Unit
{
    return Unit::factory()->create($attributes);
}

/** Assign a unit to a product (first assignment becomes the base). */
function assignUnit(
    Product $product,
    Unit $unit,
    string $role = 'selling',
    string $factor = '1',
): ProductUnit {
    return ProductUnit::factory()->create([
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'unit_role' => $role,
        'conversion_factor' => $factor,
    ]);
}

/** @param array<string, mixed> $attributes */
function createPriceList(array $attributes = []): PriceList
{
    return PriceList::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function createProductPrice(array $attributes = []): ProductPrice
{
    return ProductPrice::factory()->create($attributes);
}

/** @param array<string, mixed> $attributes */
function createSupplierProductCode(array $attributes = []): SupplierProductCode
{
    return SupplierProductCode::factory()->create($attributes);
}

/**
 * A product with a base piece (factor 1), a carton (24) and a roll
 * (100), for unit-conversion tests.
 *
 * @return array{0: Product, 1: Unit, 2: Unit, 3: Unit}
 */
function conversionProduct(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
    ]);

    $piece = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة', 'precision' => 0]);
    $carton = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'كرتونة', 'precision' => 3]);
    $roll = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'لفة', 'precision' => 3]);

    assignUnit($product, $piece, 'base', '1');
    assignUnit($product, $carton, 'selling', '24');
    assignUnit($product, $roll, 'selling', '100');

    return [$product, $piece, $carton, $roll];
}

/**
 * A priced product: base piece priced 10.00 in the default Retail
 * list, carton priced 200.00 (its own number, not 24 x 10).
 *
 * @return array{0: Product, 1: Unit, 2: Unit, 3: PriceList}
 */
function pricedProduct(): array
{
    [$product, $piece, $carton] = conversionProduct();
    $businessId = $product->business_id;

    $retail = PriceList::query()
        ->where('business_id', $businessId)
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $businessId,
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);
    createProductPrice([
        'business_id' => $businessId,
        'product_id' => $product->getKey(),
        'unit_id' => $carton->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '200.0000',
    ]);

    return [$product, $piece, $carton, $retail];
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
 * Act as the platform owner (Phase 17): the seeder-only flag plus
 * satisfied 2FA, which the console routes require.
 *
 * @param  array<string, mixed>  $attributes
 */
function actingAsPlatformOwner(array $attributes = []): User
{
    $user = User::factory()->platformOwner()->create($attributes);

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

uses(TestCase::class)->in('Architecture');
