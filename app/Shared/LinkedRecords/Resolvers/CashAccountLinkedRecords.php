<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Identity\Models\User;
use App\Shared\Dates\DisplayDate;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * A cash account's linked records (F5.10,
 * E5.18): its ledger page, its
 * reconciliations, and its recent
 * movements.
 */
final class CashAccountLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $account = CashAccount::query()->where('business_id', $business->getKey())->find($id);

        if ($account === null) {
            return null;
        }

        if (! Gate::forUser($user)->allows('viewLedger', $account)) {
            return null;
        }

        $links = [];

        // The ledger page.
        $links[] = LinkedRecords::link(
            'cash_account_ledger', $account->getKey(),
            trans('linked_records.cash_account_ledger'), null, $account->status,
            route('businesses.cash-accounts.movements', [$business, $account]),
        );

        // The reconciliations.
        $reconciliations = CashReconciliation::query()
            ->where('business_id', $business->getKey())
            ->where('cash_account_id', $account->getKey())
            ->orderByDesc('reconciliation_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        foreach ($reconciliations as $reconciliation) {
            $links[] = LinkedRecords::link(
                'cash_reconciliation', $reconciliation->getKey(),
                trans('linked_records.cash_reconciliation'), DisplayDate::date($reconciliation->reconciliation_date) ?? $reconciliation->reconciliation_date->toDateString(), $reconciliation->status,
                route('businesses.cash-accounts.reconciliations.show', [$business, $account, $reconciliation]),
                $reconciliation->variance,
            );
        }

        // The recent movements.
        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('cash_account_id', $account->getKey())
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        foreach ($movements as $movement) {
            $links[] = LinkedRecords::link(
                'cash_account_movement', $movement->getKey(),
                trans('linked_records.cash_account_movement'), $movement->movement_number,
                $movement->posting_status,
                route('businesses.linked-records.show', [$business, 'cash_account_movement', $movement->getKey()]),
                $movement->signed_amount,
            );
        }

        return [
            'type' => 'cash_account',
            'id' => $account->getKey(),
            'label' => trans('linked_records.cash_account'),
            'number' => null,
            'status' => $account->status,
            'url' => route('businesses.cash-accounts.show', [$business, $account]),
            'amount' => null,
            'links' => $links,
        ];
    }
}
