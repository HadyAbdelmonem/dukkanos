<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Support\SystemAccountRole;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Seeds the default system-role mappings (F4.2):
 * creates only the rows missing by role, pointing
 * at the template account by code. Roles whose
 * template account does not exist (the business
 * never seeded the chart) are skipped — the page
 * shows them as unmapped. Seeding twice creates
 * no duplicates.
 */
final class SeedDefaultAccountMappingsAction extends Action
{
    /** @return list<AccountMapping> */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;
        $businessId = $business->getKey();
        $created = [];

        foreach (SystemAccountRole::roles() as $role) {
            $exists = AccountMapping::query()
                ->where('business_id', $businessId)
                ->where('system_role', $role['key'])
                ->exists();

            if ($exists || $role['default_code'] === null) {
                continue;
            }

            $account = ChartOfAccount::query()
                ->where('business_id', $businessId)
                ->where('code', $role['default_code'])
                ->first();

            if ($account === null) {
                continue;
            }

            $created[] = AccountMapping::create([
                'business_id' => $businessId,
                'system_role' => $role['key'],
                'gl_account_id' => $account->getKey(),
            ]);
        }

        if ($created !== []) {
            AuditLogger::record('accounting.mappings_seeded', $business, [
                'created' => count($created),
            ], $actor, $businessId);
        }

        return $created;
    }
}
