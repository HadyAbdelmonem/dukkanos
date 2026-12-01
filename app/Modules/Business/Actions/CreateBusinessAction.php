<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Create a business (F2.3): the business row, its settings row with
 * the defaults, and the audit row commit together. The creating user
 * becomes the provisional owner (plan §0.4).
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
            'owner_user_id' => $owner->getKey(),
        ]);

        BusinessSettings::create([
            'business_id' => $business->getKey(),
        ]);

        AuditLogger::record('business.created', $business, [], $owner, $business->getKey());

        return $business;
    }
}
