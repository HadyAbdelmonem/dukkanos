<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Creates a custom chart account (F4.1): the code
 * is unique per business, and a parent must have
 * the same account type (the tree rolls up by
 * type). The code is immutable after creation.
 */
final class CreateChartAccountAction extends Action
{
    protected function handle(mixed ...$args): ChartOfAccount
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;
        $businessId = $business->getKey();

        $parent = null;
        if (! empty($data['parent_id'])) {
            $parent = ChartOfAccount::query()
                ->where('business_id', $businessId)
                ->findOrFail((int) $data['parent_id']);

            if ($parent->account_type !== $data['account_type']) {
                throw ValidationException::withMessages([
                    'parent_id' => trans('accounting.chart_parent_type'),
                ]);
            }
        }

        $account = ChartOfAccount::create([
            'business_id' => $businessId,
            'parent_id' => $parent?->getKey(),
            'code' => $data['code'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'account_type' => $data['account_type'],
            'normal_balance' => $data['normal_balance'],
            'is_system' => false,
            'is_active' => true,
        ]);

        AuditLogger::record('accounting.chart_created', $account, [
            'code' => $account->code,
        ], $actor, $businessId);

        return $account;
    }
}
