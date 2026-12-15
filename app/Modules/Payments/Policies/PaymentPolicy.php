<?php

declare(strict_types=1);

namespace App\Modules\Payments\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;

/**
 * Payment policy (F5.6). The F2.9 per-account
 * permissions gate every split account: a user
 * who cannot use an account cannot record a
 * payment from or into it. Viewing a payment
 * needs the matching read permission on at
 * least one of its accounts.
 */
final class PaymentPolicy
{
    public function viewAny(User $user, Business $business): bool
    {
        return app(PermissionService::class)->userCan($user, $business, 'cash_account.view')
            || app(PermissionService::class)->userCan($user, $business, 'cash_account.view_ledger');
    }

    public function view(User $user, Business $business, Payment $payment): bool
    {
        if ((int) $payment->business_id !== (int) $business->getKey()) {
            return false;
        }

        $service = app(PermissionService::class);

        foreach ($payment->splits as $split) {
            if ($service->userCan($user, $business, 'cash_account.view_ledger', null, null, (int) $split->cash_account_id)) {
                return true;
            }
        }

        return false;
    }

    /** The create page opens when the user can use at least one account. */
    public function create(User $user, Business $business): bool
    {
        $service = app(PermissionService::class);

        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->get(['id']);

        foreach ($accounts as $account) {
            if ($service->userCan($user, $business, 'cash_account.create_receipt', null, null, (int) $account->getKey())
                || $service->userCan($user, $business, 'cash_account.create_payment', null, null, (int) $account->getKey())) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<int, int>  $cashAccountIds */
    public function createReceipt(User $user, Business $business, array $cashAccountIds): bool
    {
        return $this->canUseAccounts($user, $business, 'cash_account.create_receipt', $cashAccountIds);
    }

    /** @param  array<int, int>  $cashAccountIds */
    public function createPayment(User $user, Business $business, array $cashAccountIds): bool
    {
        return $this->canUseAccounts($user, $business, 'cash_account.create_payment', $cashAccountIds);
    }

    public function reverse(User $user, Business $business, Payment $payment): bool
    {
        if ((int) $payment->business_id !== (int) $business->getKey()) {
            return false;
        }

        return $this->canUseAccounts(
            $user,
            $business,
            'cash_account.reverse_payment',
            $payment->splits->pluck('cash_account_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    /** @param  array<int, int>  $cashAccountIds */
    private function canUseAccounts(User $user, Business $business, string $permission, array $cashAccountIds): bool
    {
        $service = app(PermissionService::class);

        if ($cashAccountIds === []) {
            // No account leg (a credit refund): the business-wide
            // grant is the only gate that can apply.
            return $service->userCan($user, $business, $permission);
        }

        foreach ($cashAccountIds as $accountId) {
            $account = CashAccount::query()->where('business_id', $business->getKey())->where('id', $accountId)->first();

            if ($account === null) {
                return false;
            }

            if (! $service->userCan($user, $business, $permission, null, null, $accountId)) {
                return false;
            }
        }

        return true;
    }
}
