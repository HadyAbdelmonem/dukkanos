<?php

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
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
