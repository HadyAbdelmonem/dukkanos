<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\TrialState;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\SeedBusinessRoles;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Platform\Support\Subdomain;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Create a business (F2.3, memberships added in F2.4): the business
 * row, its settings row with the defaults, the five template roles,
 * the accounting foundation (default chart, mappings, fiscal-year
 * periods — F4.1–F4.3), and the creator's member row holding the
 * Owner role — all in one transaction, with the audit row.
 *
 * Phase 17: the platform provisioning action passes
 * `provisioned_owner_id` (the provisioned shop owner, P-6) and
 * `subdomain` through `$data`. Phase 18: a shop created without
 * a slug gets one generated here, so every shop has its address
 * `/s/<slug>` from birth; the slug is immutable from the shop
 * side afterwards (only the platform owner renames it).
 *
 * @param  array{name: string, activity_preset: string, is_sandbox?: bool, provisioned_owner_id?: int|null, subdomain?: string|null}  $data
 */
final class CreateBusinessAction extends Action
{
    protected function handle(mixed ...$args): Business
    {
        /** @var User $owner */
        [$owner, $data] = $args;

        $business = Business::create([
            'name' => $data['name'],
            'activity_preset' => $data['activity_preset'],
            'base_currency' => 'EGP',
            'timezone' => 'Africa/Cairo',
            'status' => Business::STATUS_ACTIVE,
            // Self-service sign-up (18 Dec 2026): a shop born through
            // the wizard gets the 14-day trial. Platform-provisioned
            // shops pass an explicit value so the console keeps
            // creating untrialed shops.
            'trial_ends_at' => $data['trial_ends_at'] ?? now()->addDays(TrialState::TRIAL_DAYS),
            'is_sandbox' => (bool) ($data['is_sandbox'] ?? false),
            // The creator owns the shop (18 Dec 2026): self-service
            // sign-up creates the shop through the wizard with no
            // platform provisioning, and the console/trial emails
            // need one owner to name. A provisioned shop still passes
            // its own owner explicitly.
            //
            // The stamp is UNIQUE (P-6), so it is written only when the
            // creator does not already own a stamped shop: a platform
            // owner creating a second shop in-app hit a unique-index
            // 500 on this line (18 Dec 2026). An unstamped shop is a
            // supported state — PlatformPresenter::ownersFor() names
            // its owner from the Owner-template membership.
            'provisioned_owner_id' => $data['provisioned_owner_id'] ?? $this->stampFor($owner),
            'subdomain' => ($data['subdomain'] ?? null) ?: Subdomain::generate((string) $data['name']),
        ]);

        BusinessSettings::create([
            'business_id' => $business->getKey(),
        ]);

        app(SeedBusinessRoles::class)->for($business);
        app(SeedDefaultAlertRulesAction::class)($business);
        app(SeedDefaultPriceList::class)->for($business);
        app(EnsureWalkInCustomerAction::class)($business);
        app(SeedDefaultPaymentMethodsAction::class)($business);

        // Accounting foundation (F4.1–F4.3): a business created
        // through the wizard used to start with no chart, no
        // mappings and no periods, so its first accounting post
        // failed (opening stock: unmapped inventory, then no
        // period for the date). All three seeders are idempotent,
        // so the demo-data seeder's identical calls are no-ops.
        app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
        app(SeedDefaultAccountMappingsAction::class)($business, $owner);
        // The periods follow the settings default fiscal-year start
        // (01-01): if the wizard user later changes fiscal_year_start
        // in step 2, the periods seeded here follow the default — a
        // narrow, non-breaking edge (the periods still exist and work).
        app(GenerateFiscalYearPeriodsAction::class)($business, (int) now()->format('Y'), $owner);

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

        AuditLogger::record('business.created', $business, [], $owner, $business->getKey());

        return $business;
    }

    /**
     * The creator's id, when `businesses.provisioned_owner_id` is still
     * free for it; null when this account already owns a stamped shop
     * (the column is unique, P-6).
     */
    private function stampFor(User $owner): ?int
    {
        $taken = DB::table('businesses')
            ->where('provisioned_owner_id', (int) $owner->getKey())
            ->exists();

        return $taken ? null : (int) $owner->getKey();
    }
}
