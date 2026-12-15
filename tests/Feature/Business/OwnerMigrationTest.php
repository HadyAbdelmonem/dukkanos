<?php

use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\PermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * Proves migration 000015 (F2.4, plan §0.6) on real pre-migration
 * data. The test re-adds the provisional columns, writes F2.3-era
 * rows into them, runs the migration, and asserts the owner became
 * an active member with the Owner role — and that both columns are
 * gone afterwards.
 *
 * Note: on a fresh database the migration's loop is a no-op (there
 * are no businesses yet when migrate:fresh runs). This test is the
 * only place the data path runs; it mirrors what happens when the
 * owner's Windows machine migrates an F2.3 database.
 */
it('migrates the provisional owner link into a membership', function () {
    // Mirror the F2.3 state exactly: the column carried a foreign
    // key AND an index (migration 000005), and the migration drops
    // both before dropping the column.
    Schema::table('businesses', function (Blueprint $table) {
        $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
        $table->index('owner_user_id');
    });
    Schema::table('users', function (Blueprint $table) {
        $table->boolean('is_owner')->default(false);
    });

    $user = createUser();
    $business = createBusiness();

    DB::table('businesses')
        ->where('id', $business->getKey())
        ->update(['owner_user_id' => $user->getKey()]);
    DB::table('users')
        ->where('id', $user->getKey())
        ->update(['is_owner' => true]);

    /** @var object{up: callable} $migration */
    $migration = require database_path('migrations/2026_12_01_000015_migrate_provisional_owner_links.php');

    $migration->up();

    /** @var BusinessMember $member */
    $member = BusinessMember::query()
        ->where('business_id', $business->getKey())
        ->where('user_id', $user->getKey())
        ->firstOrFail();

    expect($member->status)->toBe(BusinessMember::STATUS_ACTIVE)
        ->and($member->joined_at)->not->toBeNull()
        ->and(app(PermissionService::class)->isOwnerOf($user, $business))->toBeTrue()
        ->and(Schema::hasColumn('businesses', 'owner_user_id'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'is_owner'))->toBeFalse();
});

it('has no provisional owner columns after migrate:fresh', function () {
    expect(Schema::hasColumn('businesses', 'owner_user_id'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'is_owner'))->toBeFalse()
        ->and(Schema::hasTable('business_members'))->toBeTrue()
        ->and(Schema::hasTable('roles'))->toBeTrue()
        ->and(Schema::hasTable('permissions'))->toBeTrue()
        ->and(Schema::hasTable('role_permissions'))->toBeTrue()
        ->and(Schema::hasTable('member_roles'))->toBeTrue();
});
