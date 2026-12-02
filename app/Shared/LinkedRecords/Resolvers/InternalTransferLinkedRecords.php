<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * The transfer's linked records (F5.10,
 * E5.18): its three journal legs, its
 * movements, its reversal, and its two
 * accounts.
 */
final class InternalTransferLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $transfer = InternalTransfer::query()->where('business_id', $business->getKey())->find($id);

        if ($transfer === null) {
            return null;
        }

        if (! Gate::forUser($user)->allows('view', $transfer)) {
            return null;
        }

        $links = [];

        $canViewJournals = Gate::forUser($user)->allows('view', [JournalEntry::class, $business]);

        // The three journal legs share the transfer as their source.
        $entries = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->whereIn('source_type', ['internal_transfer_dispatch', 'internal_transfer_receive', 'internal_transfer_fee'])
            ->where('source_id', $transfer->getKey())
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

        // The movements written for this transfer.
        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'internal_transfer')
            ->where('source_id', $transfer->getKey())
            ->orderBy('id')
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

        // The reversal transfer.
        if ($transfer->reversed_by_id !== null) {
            $reversal = InternalTransfer::query()->where('business_id', $business->getKey())->find($transfer->reversed_by_id);

            if ($reversal !== null) {
                $links[] = LinkedRecords::link(
                    'internal_transfer', $reversal->getKey(),
                    trans('linked_records.reversal'), $reversal->transfer_number, 'reversed',
                    route('businesses.internal-transfers.show', [$business, $reversal]),
                    $reversal->amount,
                );
            }
        }

        // The two accounts (each checked — a user who can see
        // one account must not infer the other's balance; the
        // account node carries no balance, only its name).
        foreach ([$transfer->fromAccount, $transfer->toAccount] as $account) {
            if ($account === null) {
                continue;
            }

            if (! Gate::forUser($user)->allows('viewLedger', $account)) {
                $links[] = LinkedRecords::restricted(
                    'cash_account', $account->getKey(),
                    trans('linked_records.cash_account'), null,
                );

                continue;
            }

            $links[] = LinkedRecords::link(
                'cash_account', $account->getKey(),
                trans('linked_records.cash_account'), null, $account->status,
                route('businesses.cash-accounts.show', [$business, $account]),
            );
        }

        return [
            'type' => 'internal_transfer',
            'id' => $transfer->getKey(),
            'label' => trans('linked_records.internal_transfer'),
            'number' => $transfer->transfer_number,
            'status' => $transfer->status,
            'url' => route('businesses.internal-transfers.show', [$business, $transfer]),
            'amount' => $transfer->amount,
            'links' => $links,
        ];
    }
}
