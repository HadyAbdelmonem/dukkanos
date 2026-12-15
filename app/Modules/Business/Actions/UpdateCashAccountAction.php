<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Update a cash account (F5.4). Type and
 * branch are immutable once the account has
 * an opening balance (the F5.4 half of the
 * E5.20 lifecycle rule — the movements half
 * is enforced in F5.7, when the ledger
 * exists). The code never touches the
 * opening balance; a balance is corrected
 * through an adjustment (F5.7/F6.4), never
 * by editing the account.
 *
 * @param  array{name_ar?: string, name_en?: string, type?: string, branch_id?: int|null, currency?: string, masked_identifier?: string|null, reconciliation_policy?: string, overdraft_allowed?: bool, allowed_methods?: array<int, string>|null}  $data
 * @param  array<int, int>|null  $assignedUserIds
 */
final class UpdateCashAccountAction extends Action
{
    protected function handle(mixed ...$args): CashAccount
    {
        /** @var Business $business */
        /** @var CashAccount $account */
        /** @var User $actor */
        [$business, $account, $data, $assignedUserIds, $actor] = $args;
        $businessId = (int) $business->getKey();

        // The type/branch are immutable once the account has an opening
        // balance (F5.4) or any movement (F5.7, the movements half of
        // E5.20) — history must never be re-typed retroactively.
        $hasHistory = $account->opening_balance !== '0.0000'
            || CashAccountMovement::query()->where('cash_account_id', $account->getKey())->exists();

        if (($data['type'] ?? null) !== null && $data['type'] !== $account->type && $hasHistory) {
            throw ValidationException::withMessages([
                'type' => trans('cash_accounts.type_immutable'),
            ]);
        }

        if (array_key_exists('branch_id', $data) && $data['branch_id'] !== $account->branch_id && $hasHistory) {
            throw ValidationException::withMessages([
                'branch_id' => trans('cash_accounts.branch_immutable'),
            ]);
        }

        CreateCashAccountAction::guardScope($businessId, $data, $assignedUserIds ?? []);
        CreateCashAccountAction::guardDistinctNames($business, $data, $account);

        $account->update([
            'name_ar' => $data['name_ar'] ?? $account->name_ar,
            'name_en' => $data['name_en'] ?? $account->name_en,
            'type' => $data['type'] ?? $account->type,
            'branch_id' => array_key_exists('branch_id', $data) ? $data['branch_id'] : $account->branch_id,
            'currency' => $data['currency'] ?? $account->currency,
            'masked_identifier' => array_key_exists('masked_identifier', $data) ? $data['masked_identifier'] : $account->masked_identifier,
            'reconciliation_policy' => $data['reconciliation_policy'] ?? $account->reconciliation_policy ?? CashAccount::RECONCILIATION_NONE,
            'overdraft_allowed' => $data['overdraft_allowed'] ?? $account->overdraft_allowed ?? false,
            'allowed_methods' => array_key_exists('allowed_methods', $data) ? $data['allowed_methods'] : $account->allowed_methods,
        ]);

        if ($assignedUserIds !== null) {
            $account->assignedUsers()->sync($assignedUserIds);
        }

        AuditLogger::record('cash_account.updated', $account, [], $actor, $businessId);

        return $account;
    }
}
