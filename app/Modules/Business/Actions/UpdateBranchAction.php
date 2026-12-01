<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Update a branch (F2.3): both display names. The update and its
 * audit row commit together.
 *
 * @param  array{name_ar?: string, name_en?: string}  $data
 */
final class UpdateBranchAction extends Action
{
    protected function handle(mixed ...$args): Branch
    {
        /** @var Branch $branch */
        /** @var User $actor */
        [$branch, $data, $actor] = $args;

        $changes = [];

        foreach (['name_ar', 'name_en'] as $field) {
            if (array_key_exists($field, $data) && $branch->getAttribute($field) !== $data[$field]) {
                $changes[$field] = [
                    'old' => $branch->getAttribute($field),
                    'new' => $data[$field],
                ];
            }
        }

        $branch->update($data);

        AuditLogger::record('branch.updated', $branch, $changes, $actor, $branch->business_id);

        return $branch;
    }
}
