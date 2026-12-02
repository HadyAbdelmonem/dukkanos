<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Change a cash account's status (F5.4,
 * E5.20). Allowed transitions: active ↔
 * frozen, active/frozen → archived,
 * archived → active. Freezing or archiving
 * prevents new use but preserves the
 * statement history; nothing is ever
 * deleted.
 */
final class SetCashAccountStatusAction extends Action
{
    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        CashAccount::STATUS_ACTIVE => [CashAccount::STATUS_FROZEN, CashAccount::STATUS_ARCHIVED],
        CashAccount::STATUS_FROZEN => [CashAccount::STATUS_ACTIVE, CashAccount::STATUS_ARCHIVED],
        CashAccount::STATUS_ARCHIVED => [CashAccount::STATUS_ACTIVE],
    ];

    protected function handle(mixed ...$args): CashAccount
    {
        /** @var Business $business */
        /** @var CashAccount $account */
        /** @var User $actor */
        [$business, $account, $status, $actor] = $args;

        if (! in_array($status, self::TRANSITIONS[$account->status] ?? [], true)) {
            throw ValidationException::withMessages([
                'status' => trans('cash_accounts.status_transition_invalid'),
            ]);
        }

        $from = $account->status;

        $account->update(['status' => $status]);

        AuditLogger::record('cash_account.status_changed', $account, [
            'from' => $from,
            'to' => $status,
        ], $actor, (int) $business->getKey());

        return $account;
    }
}
