<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Support\DefaultChartOfAccounts;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Seeds the default chart template (F4.1): creates
 * only the rows missing by code, so seeding twice
 * creates no duplicates (E4.1). Parents are
 * resolved by code — the template is ordered
 * parents-first.
 */
final class SeedDefaultChartOfAccountsAction extends Action
{
    /** @return list<ChartOfAccount> */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;
        $businessId = $business->getKey();
        $created = [];

        foreach (DefaultChartOfAccounts::accounts() as $row) {
            $existing = ChartOfAccount::query()
                ->where('business_id', $businessId)
                ->where('code', $row['code'])
                ->first();

            if ($existing !== null) {
                continue;
            }

            $parentId = null;
            if ($row['parent'] !== null) {
                $parentId = ChartOfAccount::query()
                    ->where('business_id', $businessId)
                    ->where('code', $row['parent'])
                    ->value('id');
            }

            $created[] = ChartOfAccount::create([
                'business_id' => $businessId,
                'parent_id' => $parentId,
                'code' => $row['code'],
                'name_ar' => $row['name_ar'],
                'name_en' => $row['name_en'],
                'account_type' => $row['account_type'],
                'normal_balance' => $row['normal_balance'],
                'is_system' => true,
                'is_active' => true,
            ]);
        }

        if ($created !== []) {
            AuditLogger::record('accounting.chart_seeded', $business, [
                'created' => count($created),
            ], $actor, $businessId);
        }

        return $created;
    }
}
