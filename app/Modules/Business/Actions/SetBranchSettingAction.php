<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BranchSettings;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use InvalidArgumentException;

/**
 * Set one branch setting (F2.3). Upserts the key-value row: setting
 * the same key twice updates it, never duplicates it. The key must
 * be on the allowlist (`config/branch_settings.php`); the Form
 * Request validates first, this is the domain guard.
 */
final class SetBranchSettingAction extends Action
{
    protected function handle(mixed ...$args): BranchSettings
    {
        /** @var Branch $branch */
        /** @var User $actor */
        [$branch, $key, $value, $actor] = $args;

        /** @var array<int, string> $allowed */
        $allowed = config('branch_settings.allowed_keys', []);

        if (! in_array($key, $allowed, true)) {
            throw new InvalidArgumentException("Unknown branch setting key: {$key}.");
        }

        /** @var BranchSettings|null $existing */
        $existing = $branch->settings()->where('setting_key', $key)->first();

        $changes = [
            'setting_key' => $key,
            'old' => $existing?->setting_value,
            'new' => $value,
        ];

        /** @var BranchSettings $setting */
        $setting = $branch->settings()->updateOrCreate(
            ['setting_key' => $key],
            ['setting_value' => $value],
        );

        AuditLogger::record('branch.setting_set', $setting, $changes, $actor, $branch->business_id);

        return $setting;
    }
}
