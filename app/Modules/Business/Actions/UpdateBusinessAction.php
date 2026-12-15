<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Update a business (F2.3): name and activity preset. The update and
 * its audit row commit together.
 *
 * @param  array{name?: string, activity_preset?: string}  $data
 */
final class UpdateBusinessAction extends Action
{
    protected function handle(mixed ...$args): Business
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $changes = [];

        foreach (['name', 'activity_preset'] as $field) {
            if (array_key_exists($field, $data) && $business->getAttribute($field) !== $data[$field]) {
                $changes[$field] = [
                    'old' => $business->getAttribute($field),
                    'new' => $data[$field],
                ];
            }
        }

        $business->update($data);

        AuditLogger::record('business.updated', $business, $changes, $actor, $business->getKey());

        return $business;
    }
}
