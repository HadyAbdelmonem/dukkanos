<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * (De)activates a chart account (F4.1): a parent
 * cannot be deactivated while a child is active
 * (the tree must stay usable), and a deactivated
 * account can never receive a mapping (F4.2) or a
 * journal line (F4.4). There is no delete — this
 * is the only removal.
 */
final class SetChartAccountActiveAction extends Action
{
    protected function handle(mixed ...$args): ChartOfAccount
    {
        /** @var ChartOfAccount $account */
        /** @var User $actor */
        [$account, $active, $actor] = $args;

        if (! $active && $account->children()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'is_active' => trans('accounting.chart_parent_active_child'),
            ]);
        }

        $account->update(['is_active' => $active]);

        AuditLogger::record(
            $active ? 'accounting.chart_activated' : 'accounting.chart_deactivated',
            $account,
            ['code' => $account->code],
            $actor,
            $account->business_id,
        );

        return $account->refresh();
    }
}
