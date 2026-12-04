<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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

        // A partial discount-limits map merges
        // into the stored one instead of wiping
        // the keys it does not mention (F8.5).
        if (array_key_exists('discount_limits', $data) && is_array($data['discount_limits'])) {
            $data['discount_limits'] = array_merge(
                $settings->discount_limits ?? BusinessSettings::DEFAULT_DISCOUNT_LIMITS,
                $data['discount_limits'],
            );
        }

        // F12.2: a logo upload arrives as an UploadedFile — it is
        // stored on the public disk and only its path reaches the
        // settings row (the old file is deleted on replace).
        if (array_key_exists('print_logo', $data)) {
            $file = $data['print_logo'];
            unset($data['print_logo']);

            if ($file instanceof UploadedFile) {
                $old = $settings->print_logo_path;
                $data['print_logo_path'] = $file->store("business-logos/{$business->getKey()}", 'public');

                if (is_string($old) && $old !== '') {
                    Storage::disk('public')->delete($old);
                }
            }
        }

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
