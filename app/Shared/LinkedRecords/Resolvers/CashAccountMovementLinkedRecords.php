<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Models\Payment;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * A movement's linked records (F5.10,
 * E5.18): its source record (payment /
 * transfer / reconciliation), its journal,
 * and its account.
 */
final class CashAccountMovementLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $movement = CashAccountMovement::query()->where('business_id', $business->getKey())->find($id);

        if ($movement === null) {
            return null;
        }

        $account = $movement->account;

        if ($account === null || ! Gate::forUser($user)->allows('viewLedger', $account)) {
            return null;
        }

        $links = [];
        $canViewJournals = Gate::forUser($user)->allows('view', [JournalEntry::class, $business]);

        // The source record.
        if ($movement->source_type === 'payment') {
            self::linkPayment($business, $movement, $links);
        } elseif ($movement->source_type === 'internal_transfer') {
            self::linkTransfer($business, $user, $movement, $links);
        } elseif ($movement->source_type === 'cash_reconciliation') {
            self::linkReconciliation($business, $user, $movement, $links);
        }

        // The journal: the movement's source maps to the journal's
        // source — for a transfer the legs use the dispatch /
        // receive / fee source types.
        $journalSourceTypes = match ($movement->source_type) {
            'internal_transfer' => ['internal_transfer_dispatch', 'internal_transfer_receive', 'internal_transfer_fee'],
            default => [$movement->source_type],
        };

        $entries = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->whereIn('source_type', $journalSourceTypes)
            ->where('source_id', $movement->source_id)
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            if (! $canViewJournals) {
                $links[] = LinkedRecords::restricted(
                    'journal_entry', $entry->getKey(),
                    trans('linked_records.journal_entry'), $entry->document_number,
                );

                continue;
            }

            $links[] = LinkedRecords::link(
                'journal_entry', $entry->getKey(),
                trans('linked_records.journal_entry'), $entry->document_number,
                $entry->status,
                route('businesses.accounting.journals.show', [$business, $entry]),
            );
        }

        // The account (checked — no balance leaks).
        $account = $movement->account;

        if ($account !== null) {
            if (! Gate::forUser($user)->allows('viewLedger', $account)) {
                $links[] = LinkedRecords::restricted(
                    'cash_account', $account->getKey(),
                    trans('linked_records.cash_account'), null,
                );
            } else {
                $links[] = LinkedRecords::link(
                    'cash_account', $account->getKey(),
                    trans('linked_records.cash_account'), null, $account->status,
                    route('businesses.cash-accounts.show', [$business, $account]),
                );
            }
        }

        return [
            'type' => 'cash_account_movement',
            'id' => $movement->getKey(),
            'label' => trans('linked_records.cash_account_movement'),
            'number' => $movement->movement_number,
            'status' => $movement->posting_status,
            'url' => route('businesses.linked-records.show', [$business, 'cash_account_movement', $movement->getKey()]),
            'amount' => $movement->signed_amount,
            'links' => $links,
        ];
    }

    /** @param list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}> $links */
    private static function linkPayment(Business $business, CashAccountMovement $movement, array &$links): void
    {
        $payment = Payment::query()->where('business_id', $business->getKey())->find($movement->source_id);

        if ($payment === null) {
            $links[] = LinkedRecords::link('payment', $movement->source_id, trans('linked_records.payment'), $movement->source_number, 'missing', null);

            return;
        }

        $links[] = LinkedRecords::link(
            'payment', $payment->getKey(),
            trans('linked_records.payment'), $payment->document_number, $payment->status,
            route('businesses.payments.show', [$business, $payment]),
            $payment->total_amount,
        );
    }

    /** @param list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}> $links */
    private static function linkTransfer(Business $business, User $user, CashAccountMovement $movement, array &$links): void
    {
        $transfer = InternalTransfer::query()->where('business_id', $business->getKey())->find($movement->source_id);

        if ($transfer === null) {
            $links[] = LinkedRecords::link('internal_transfer', $movement->source_id, trans('linked_records.internal_transfer'), $movement->source_number, 'missing', null);

            return;
        }

        if (! Gate::forUser($user)->allows('view', $transfer)) {
            $links[] = LinkedRecords::restricted(
                'internal_transfer', $transfer->getKey(),
                trans('linked_records.internal_transfer'), $transfer->transfer_number,
            );

            return;
        }

        $links[] = LinkedRecords::link(
            'internal_transfer', $transfer->getKey(),
            trans('linked_records.internal_transfer'), $transfer->transfer_number, $transfer->status,
            route('businesses.internal-transfers.show', [$business, $transfer]),
            $transfer->amount,
        );
    }

    /** @param list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}> $links */
    private static function linkReconciliation(Business $business, User $user, CashAccountMovement $movement, array &$links): void
    {
        $reconciliation = CashReconciliation::query()->where('business_id', $business->getKey())->find($movement->source_id);

        if ($reconciliation === null) {
            $links[] = LinkedRecords::link('cash_reconciliation', $movement->source_id, trans('linked_records.cash_reconciliation'), $movement->source_number, 'missing', null);

            return;
        }

        $account = $reconciliation->account;

        if ($account === null || ! Gate::forUser($user)->allows('viewLedger', $account)) {
            $links[] = LinkedRecords::restricted(
                'cash_reconciliation', $reconciliation->getKey(),
                trans('linked_records.cash_reconciliation'), null,
            );

            return;
        }

        $links[] = LinkedRecords::link(
            'cash_reconciliation', $reconciliation->getKey(),
            trans('linked_records.cash_reconciliation'), null, $reconciliation->status,
            route('businesses.cash-accounts.reconciliations.show', [$business, $account, $reconciliation]),
            $reconciliation->variance,
        );
    }
}
