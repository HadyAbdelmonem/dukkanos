<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Update a business's settings (F2.3). The settings row is the single
 * source of truth for currency/timezone (plan §0.3): when either
 * changes, the denormalised copies on the `businesses` row are synced
 * in the same transaction.
 *
 * @param  array<string, mixed>  $data
 */
final class UpdateBusinessSettingsAction extends Action
{
    protected function handle(mixed ...$args): BusinessSettings
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        /** @var BusinessSettings $settings */
        $settings = $business->settings()->firstOrFail();

        $changes = [];

        foreach ($data as $field => $value) {
            if ($settings->getAttribute($field) !== $value) {
                $changes[$field] = [
                    'old' => $settings->getAttribute($field),
                    'new' => $value,
                ];
            }
        }

        $settings->update($data);

        $sync = [];

        if (array_key_exists('currency', $data)) {
            $sync['base_currency'] = $data['currency'];
        }

        if (array_key_exists('timezone', $data)) {
            $sync['timezone'] = $data['timezone'];
        }

        if ($sync !== []) {
            $business->update($sync);
        }

        AuditLogger::record('business.settings_updated', $settings, $changes, $actor, $business->getKey());

        return $settings;
    }
}
