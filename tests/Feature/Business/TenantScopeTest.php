<?php

use App\Models\AuditLog;
use App\Models\DocumentSequence;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Services\PermissionService;
use App\Shared\Tenancy\TenantContext;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tenantContext(): TenantContext
{
    return app(TenantContext::class);
}

/** @return array{Business, Business} */
function twoBusinesses(): array
{
    $a = createBusiness();
    $b = createBusiness();

    createBranch(['business_id' => $a->getKey(), 'name_ar' => 'فرع أ']);
    createBranch(['business_id' => $b->getKey(), 'name_ar' => 'فرع ب']);

    DocumentSequence::create([
        'business_id' => $a->getKey(), 'branch_id' => null,
        'document_type' => 'INV', 'prefix' => 'A-', 'padding' => 4, 'next_number' => 1,
    ]);
    DocumentSequence::create([
        'business_id' => $b->getKey(), 'branch_id' => null,
        'document_type' => 'INV', 'prefix' => 'B-', 'padding' => 4, 'next_number' => 1,
    ]);

    return [$a, $b];
}

it('narrows branch queries to the resolved tenant', function () {
    [$a, $b] = twoBusinesses();

    tenantContext()->set($a);
    expect(Branch::query()->pluck('business_id')->all())->toBe([$a->getKey()]);

    tenantContext()->set($b);
    expect(Branch::query()->pluck('business_id')->all())->toBe([$b->getKey()]);

    tenantContext()->clear();
    expect(Branch::query()->count())->toBe(2);
});

it('narrows roles, members, settings and sequences to the resolved tenant', function () {
    [$a, $b] = twoBusinesses();

    // Each factory business seeds 5 template roles + 1 settings row.
    tenantContext()->set($a);
    expect(Role::query()->count())->toBe(5)
        ->and(Role::query()->pluck('business_id')->unique()->all())->toBe([$a->getKey()])
        ->and(BusinessSettings::query()->pluck('business_id')->all())->toBe([$a->getKey()])
        ->and(DocumentSequence::query()->pluck('business_id')->all())->toBe([$a->getKey()]);

    tenantContext()->set($b);
    expect(Role::query()->count())->toBe(5)
        ->and(BusinessSettings::query()->pluck('business_id')->all())->toBe([$b->getKey()]);

    tenantContext()->clear();
    expect(Role::query()->count())->toBe(10)
        ->and(BusinessSettings::query()->count())->toBe(2)
        ->and(DocumentSequence::query()->count())->toBe(2);
});

it('narrows audit reads to the tenant and hides system rows while a context is set', function () {
    [$a, $b] = twoBusinesses();

    AuditLog::create(['business_id' => $a->getKey(), 'action' => 'test.a', 'changes' => []]);
    AuditLog::create(['business_id' => $b->getKey(), 'action' => 'test.b', 'changes' => []]);
    AuditLog::create(['business_id' => null, 'action' => 'auth.login', 'changes' => []]);

    tenantContext()->set($a);
    expect(AuditLog::query()->pluck('action')->all())->toBe(['test.a']);

    tenantContext()->clear();
    expect(AuditLog::query()->count())->toBe(3);
});

it('returns all rows with the scope bypassed even when a context is set', function () {
    [$a] = twoBusinesses();

    tenantContext()->set($a);
    expect(Branch::query()->withoutGlobalScope(TenantScope::class)->count())->toBe(2);
});

it('keeps cross-business checks working while a context is set', function () {
    $ownerA = createUser();
    $a = createBusinessFor($ownerA);
    $ownerB = createUser();
    $b = createBusinessFor($ownerB);

    // The context is A; the owner of B must still be recognised as
    // an owner somewhere (isOwnerAnywhere bypasses the scope).
    tenantContext()->set($a);
    expect(app(PermissionService::class)->isOwnerAnywhere($ownerB))->toBeTrue()
        ->and(app(PermissionService::class)->isOwnerAnywhere($ownerA))->toBeTrue();

    // And a member row for B is still visible to the service layer
    // through the explicit bypass, not through the scoped query.
    expect(BusinessMember::query()->count())->toBe(1)
        ->and(BusinessMember::query()->withoutGlobalScope(TenantScope::class)->count())->toBe(2);
});
