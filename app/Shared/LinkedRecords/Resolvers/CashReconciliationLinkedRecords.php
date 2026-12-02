<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Identity\Models\User;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * A reconciliation's linked records (F5.10,
 * E5.18): its adjustment movement + journal
 * and its matched movements.
 */
final class CashReconciliationLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $reconciliation = CashReconciliation::query()->where('business_id', $business->getKey())->find($id);

        if ($reconciliation === null) {
            return null;
        }

        $account = $reconciliation->account;

        if ($account === null || ! Gate::forUser($user)->allows('viewLedger', $account)) {
            return null;
        }

        $links = [];
        $canViewJournals = Gate::forUser($user)->allows('view', [JournalEntry::class, $business]);

        // The adjustment movement + journal.
        $movement = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'cash_reconciliation')
            ->where('source_id', $reconciliation->getKey())
            ->first();

        if ($movement !== null) {
            $links[] = LinkedRecords::link(
                'cash_account_movement', $movement->getKey(),
                trans('linked_records.cash_account_movement'), $movement->movement_number,
                $movement->posting_status,
                route('businesses.linked-records.show', [$business, 'cash_account_movement', $movement->getKey()]),
                $movement->signed_amount,
            );
        }

        $entry = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'cash_reconciliation')
            ->where('source_id', $reconciliation->getKey())
            ->first();

        if ($entry !== null) {
            if (! $canViewJournals) {
                $links[] = LinkedRecords::restricted(
                    'journal_entry', $entry->getKey(),
                    trans('linked_records.journal_entry'), $entry->document_number,
                );
            } else {
                $links[] = LinkedRecords::link(
                    'journal_entry', $entry->getKey(),
                    trans('linked_records.journal_entry'), $entry->document_number, $entry->status,
                    route('businesses.accounting.journals.show', [$business, $entry]),
                );
            }
        }

        // The matched movements.
        foreach ($reconciliation->matches as $match) {
            $matched = $match->movement;

            if ($matched === null) {
                continue;
            }

            $links[] = LinkedRecords::link(
                'cash_account_movement', $matched->getKey(),
                trans('linked_records.matched_movement'), $matched->movement_number,
                $matched->posting_status,
                route('businesses.linked-records.show', [$business, 'cash_account_movement', $matched->getKey()]),
                $matched->signed_amount,
            );
        }

        // The account — the resolver's top gate already
        // checked viewLedger on it, so it is linkable here.
        $links[] = LinkedRecords::link(
            'cash_account', $account->getKey(),
            trans('linked_records.cash_account'), null, $account->status,
            route('businesses.cash-accounts.show', [$business, $account]),
        );

        return [
            'type' => 'cash_reconciliation',
            'id' => $reconciliation->getKey(),
            'label' => trans('linked_records.cash_reconciliation'),
            'number' => null,
            'status' => $reconciliation->status,
            'url' => route('businesses.cash-accounts.reconciliations.show', [$business, $account, $reconciliation]),
            'amount' => $reconciliation->variance,
            'links' => $links,
        ];
    }
}
