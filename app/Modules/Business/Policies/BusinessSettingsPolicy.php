<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;

/** Business-settings access (F2.3): through the business owner. */
final class BusinessSettingsPolicy
{
    public function view(User $user, BusinessSettings $settings): bool
    {
        return $settings->business->isOwnedBy($user);
    }

    public function update(User $user, BusinessSettings $settings): bool
    {
        return $settings->business->isOwnedBy($user);
    }
}
