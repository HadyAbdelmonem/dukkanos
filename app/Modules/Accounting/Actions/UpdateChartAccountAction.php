<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Edits a chart account (F4.1): names and parent
 * only. The code is immutable, and the type is
 * immutable too — changing either would rewrite
 * what mappings (F4.2) and journals (F4.4) mean.
 * A new parent must have the same type and must
 * not be the account itself or one of its
 * descendants.
 */
final class UpdateChartAccountAction extends Action
{
    protected function handle(mixed ...$args): ChartOfAccount
    {
        /** @var ChartOfAccount $account */
        /** @var User $actor */
        [$account, $data, $actor] = $args;

        $parent = null;
        if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null) {
            $parent = ChartOfAccount::query()
                ->where('business_id', $account->business_id)
                ->findOrFail((int) $data['parent_id']);

            if ($parent->account_type !== $account->account_type) {
                throw ValidationException::withMessages([
                    'parent_id' => trans('accounting.chart_parent_type'),
                ]);
            }

            if ((int) $parent->getKey() === (int) $account->getKey()
                || $this->isDescendant($account, $parent)) {
                throw ValidationException::withMessages([
                    'parent_id' => trans('accounting.chart_parent_cycle'),
                ]);
            }
        }

        $account->update([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? $account->name_en,
            // When the request omits the parent, keep the
            // current one — never detach silently.
            'parent_id' => array_key_exists('parent_id', $data)
                ? $parent?->getKey()
                : $account->parent_id,
        ]);

        AuditLogger::record('accounting.chart_updated', $account, [
            'code' => $account->code,
        ], $actor, $account->business_id);

        return $account->refresh();
    }

    private function isDescendant(ChartOfAccount $account, ChartOfAccount $candidate): bool
    {
        $cursor = $candidate->parent;

        while ($cursor !== null) {
            if ((int) $cursor->getKey() === (int) $account->getKey()) {
                return true;
            }

            $cursor = $cursor->parent;
        }

        return false;
    }
}
