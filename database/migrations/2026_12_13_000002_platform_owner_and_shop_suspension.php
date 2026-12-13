<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 17 (Platform Roadmap v1, F17.1/F17.4/F17.5/F17.9):
 *
 * - `users.is_platform_owner`: the single platform-authority flag.
 *   Default false, indexed, granted ONLY by PlatformOwnerSeeder —
 *   never mass-assignable, never settable through the app UI.
 * - `businesses.status` gains the `suspended` value (string column,
 *   no schema change needed) with `suspended_at`/`suspended_reason`.
 * - `businesses.provisioned_owner_id` (deliberately not
 *   `owner_user_id` — that was the F2.3 provisional link dropped
 *   by migration 000015, and reusing the name would resurrect
 *   its meaning): the provisioned shop owner's user
 *   id, UNIQUE (decision P-6: one business per shop owner). It is
 *   nullable: businesses that predate Phase 17 are grandfathered —
 *   the backfill below only stamps an owner who owns exactly one
 *   business, so a legacy user who already owns several shops
 *   never breaks this migration or the unique index. New shops
 *   created from the platform console always stamp it, so the
 *   database itself refuses a second provisioned shop for the
 *   same owner even if the provisioning action is bypassed.
 * - `businesses.subdomain`: stored at creation (F17.4); tenant
 *   resolution by subdomain is Phase 18 and is NOT built here.
 * - `platform_provisioning_requests`: the idempotency ledger for
 *   create-shop (F17.4). One row per idempotency key, written in
 *   the same transaction as the shop; `payload_hash` is an HMAC
 *   of the canonical payload (never the payload, never a
 *   password) so a reused key with a different payload is a 409.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_owner')->default(false)->index();
        });

        Schema::table('businesses', function (Blueprint $table): void {
            $table->foreignId('provisioned_owner_id')->nullable()->unique()
                ->constrained('users')->nullOnDelete();
            $table->string('subdomain', 63)->nullable()->unique();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason')->nullable();
        });

        Schema::create('platform_provisioning_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('idempotency_key', 128)->unique();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('payload_hash', 64);
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->backfillOwnerUserId();
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_provisioning_requests');

        Schema::table('businesses', function (Blueprint $table): void {
            // Unique indexes first: SQLite refuses to drop a
            // column its index still references.
            $table->dropUnique(['provisioned_owner_id']);
            $table->dropUnique(['subdomain']);
        });

        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('provisioned_owner_id');
            $table->dropColumn(['subdomain', 'suspended_at', 'suspended_reason']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_platform_owner']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_platform_owner');
        });
    }

    /**
     * Stamp `provisioned_owner_id` from the existing Owner-template
     * memberships, but only where that user owns exactly one
     * business (see the class docblock: legacy multi-shop owners
     * stay NULL rather than violating the unique index). The
     * earliest active Owner membership wins when a shop has more
     * than one owner.
     */
    private function backfillOwnerUserId(): void
    {
        $owners = DB::table('business_members')
            ->join('member_roles', 'member_roles.business_member_id', '=', 'business_members.id')
            ->join('roles', 'roles.id', '=', 'member_roles.role_id')
            ->where('roles.template', 'owner')
            ->where('business_members.status', 'active')
            ->orderBy('business_members.id')
            ->get(['business_members.business_id', 'business_members.user_id']);

        /** @var array<int, int> $firstOwnerByBusiness */
        $firstOwnerByBusiness = [];
        /** @var array<int, int> $businessesPerOwner */
        $businessesPerOwner = [];

        foreach ($owners as $row) {
            $businessId = (int) $row->business_id;
            $userId = (int) $row->user_id;

            if (! isset($firstOwnerByBusiness[$businessId])) {
                $firstOwnerByBusiness[$businessId] = $userId;
                $businessesPerOwner[$userId] = ($businessesPerOwner[$userId] ?? 0) + 1;
            }
        }

        foreach ($firstOwnerByBusiness as $businessId => $userId) {
            if (($businessesPerOwner[$userId] ?? 0) === 1) {
                DB::table('businesses')
                    ->where('id', $businessId)
                    ->update(['provisioned_owner_id' => $userId]);
            }
        }
    }
};
