<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;

/**
 * The one seam F4.4's PostingService and F4.8's
 * matrix call to resolve a system role to its GL
 * account (F4.2). Unmapped → null; the caller
 * decides what that means (F4.4 refuses to post).
 */
final class AccountMappingResolver
{
    public static function accountFor(Business $business, string $role): ?ChartOfAccount
    {
        $mapping = AccountMapping::query()
            ->where('business_id', $business->getKey())
            ->where('system_role', $role)
            ->first();

        if ($mapping === null) {
            return null;
        }

        /** @var ChartOfAccount|null $account */
        $account = ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->find($mapping->gl_account_id);

        return $account;
    }
}
