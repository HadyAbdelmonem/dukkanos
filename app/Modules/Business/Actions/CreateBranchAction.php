<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Create a branch under an owned business (F2.3). The branch and its
 * audit row commit together.
 *
 * @param  array{name_ar: string, name_en: string}  $data
 */
final class CreateBranchAction extends Action
{
    protected function handle(mixed ...$args): Branch
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $branch = Branch::create([
            'business_id' => $business->getKey(),
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'status' => Branch::STATUS_ACTIVE,
        ]);

        AuditLogger::record('branch.created', $branch, [], $actor, $business->getKey());

        return $branch;
    }
}
