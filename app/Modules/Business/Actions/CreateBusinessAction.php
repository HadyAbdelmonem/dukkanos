<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\MemberRole;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\SeedBusinessRoles;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Shared\Audit\AuditLogger;

/**
 * Create a business (F2.3, memberships added in F2.4): the business
 * row, its settings row with the defaults, the five template roles,
 * and the creator's member row holding the Owner role — all in one
 * transaction, with the audit row.
 *
 * @param  array{name: string, activity_preset: string}  $data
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
            'is_sandbox' => (bool) ($data['is_sandbox'] ?? false),
        ]);

        BusinessSettings::create([
            'business_id' => $business->getKey(),
        ]);

        app(SeedBusinessRoles::class)->for($business);
        app(SeedDefaultAlertRulesAction::class)($business);
        app(SeedDefaultPriceList::class)->for($business);
        app(EnsureWalkInCustomerAction::class)($business);
        app(SeedDefaultPaymentMethodsAction::class)($business);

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
}
