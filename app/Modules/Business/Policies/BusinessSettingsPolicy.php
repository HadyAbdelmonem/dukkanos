<?php

declare(strict_types=1);

namespace App\Modules\Business\Policies;

use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/** Business-settings access (F2.4): permission checks. */
final class BusinessSettingsPolicy
{
    public function view(User $user, BusinessSettings $settings): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $settings->business,
            'business.settings.view',
        );
    }

    public function update(User $user, BusinessSettings $settings): bool
    {
        return app(PermissionService::class)->userCan(
            $user,
            $settings->business,
            'business.settings.update',
        );
    }
}
