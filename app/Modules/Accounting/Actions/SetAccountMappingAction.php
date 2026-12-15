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
use Illuminate\Validation\ValidationException;

/**
 * Sets (or removes) one system-role mapping
 * (F4.2). The account is resolved scoped to the
 * business — a foreign account 404s. An inactive
 * account or an incompatible account type is
 * refused. Setting the account to null removes
 * the mapping row.
 */
final class SetAccountMappingAction extends Action
{
    protected function handle(mixed ...$args): ?AccountMapping
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $role, $accountId, $actor] = $args;
        $businessId = $business->getKey();

        $definition = SystemAccountRole::find($role);

        if ($definition === null) {
            throw ValidationException::withMessages([
                'system_role' => trans('accounting.mapping_unknown_role'),
            ]);
        }

        if ($accountId === null) {
            $deleted = AccountMapping::query()
                ->where('business_id', $businessId)
                ->where('system_role', $role)
                ->delete();

            if ($deleted > 0) {
                AuditLogger::record('accounting.mapping_removed', $business, [
                    'system_role' => $role,
                ], $actor, $businessId);
            }

            return null;
        }

        $account = ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->findOrFail((int) $accountId);

        if (! $account->is_active) {
            throw ValidationException::withMessages([
                'gl_account_id' => trans('accounting.mapping_inactive_account'),
            ]);
        }

        if (! in_array($account->account_type, $definition['allowed_types'], true)) {
            throw ValidationException::withMessages([
                'gl_account_id' => trans('accounting.mapping_incompatible_type'),
            ]);
        }

        $mapping = AccountMapping::query()->updateOrCreate(
            ['business_id' => $businessId, 'system_role' => $role],
            ['gl_account_id' => $account->getKey()],
        );

        AuditLogger::record('accounting.mapping_updated', $mapping, [
            'system_role' => $role,
            'gl_account_id' => $account->getKey(),
        ], $actor, $businessId);

        return $mapping;
    }
}
