<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\JournalSourceLink;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Models\Payment;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * A journal entry's linked records (F5.10,
 * E5.18): its source document (via the
 * F4.7 resolver), its lines' accounts, and
 * its reversal / the entry it reverses.
 */
final class JournalEntryLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $entry = JournalEntry::query()->where('business_id', $business->getKey())->find($id);

        if ($entry === null) {
            return null;
        }

        if (! Gate::forUser($user)->allows('view', [JournalEntry::class, $business])) {
            return null;
        }

        $entry->loadMissing(['lines.account']);

        $links = [];

        // The source document (the F4.7 resolver already returns
        // only same-business links, or null for a safe status).
        $source = JournalSourceLink::for($business, $entry);

        if ($source !== null) {
            $links[] = LinkedRecords::link(
                'source', $entry->source_id,
                trans('linked_records.source_document'), $entry->document_number, $entry->status,
                $source['url'],
            );
        }

        // The reversal / the entry this one reverses.
        if ($entry->reversed_by_id !== null) {
            $reversal = JournalEntry::query()->where('business_id', $business->getKey())->find($entry->reversed_by_id);

            if ($reversal !== null) {
                $links[] = LinkedRecords::link(
                    'journal_entry', $reversal->getKey(),
                    trans('linked_records.reversal'), $reversal->document_number, 'reversed',
                    route('businesses.accounting.journals.show', [$business, $reversal]),
                );
            }
        }

        if ($entry->source_type === 'journal_reversal') {
            $original = JournalEntry::query()->where('business_id', $business->getKey())->find($entry->source_id);

            if ($original !== null) {
                $links[] = LinkedRecords::link(
                    'journal_entry', $original->getKey(),
                    trans('linked_records.original_entry'), $original->document_number, 'reversed',
                    route('businesses.accounting.journals.show', [$business, $original]),
                );
            }
        }

        // The lines' accounts (each checked — no balance leaks).
        $seen = [];

        foreach ($entry->lines as $line) {
            $account = $line->account;

            if ($account === null || isset($seen[$account->getKey()])) {
                continue;
            }

            $seen[$account->getKey()] = true;

            $links[] = LinkedRecords::link(
                'chart_account', $account->getKey(),
                trans('linked_records.chart_account'), $account->code, $account->is_active ? 'active' : 'inactive',
                route('businesses.accounting.chart.index', $business),
            );
        }

        // The source payment / transfer, when the entry's source
        // is one of those (the F4.7 link above already covers the
        // transfer show page; the payment and transfer links here
        // give the drill-down its own nodes).
        if ($entry->source_type === 'payment') {
            $payment = Payment::query()->where('business_id', $business->getKey())->find($entry->source_id);

            if ($payment !== null) {
                $links[] = LinkedRecords::link(
                    'payment', $payment->getKey(),
                    trans('linked_records.payment'), $payment->document_number, $payment->status,
                    route('businesses.payments.show', [$business, $payment]),
                    $payment->total_amount,
                );
            }
        }

        if (in_array($entry->source_type, ['internal_transfer_dispatch', 'internal_transfer_receive', 'internal_transfer_fee'], true)) {
            $transfer = InternalTransfer::query()->where('business_id', $business->getKey())->find($entry->source_id);

            if ($transfer !== null && Gate::forUser($user)->allows('view', $transfer)) {
                $links[] = LinkedRecords::link(
                    'internal_transfer', $transfer->getKey(),
                    trans('linked_records.internal_transfer'), $transfer->transfer_number, $transfer->status,
                    route('businesses.internal-transfers.show', [$business, $transfer]),
                    $transfer->amount,
                );
            }
        }

        return [
            'type' => 'journal_entry',
            'id' => $entry->getKey(),
            'label' => trans('linked_records.journal_entry'),
            'number' => $entry->document_number,
            'status' => $entry->status,
            'url' => route('businesses.accounting.journals.show', [$business, $entry]),
            'amount' => null,
            'links' => $links,
        ];
    }
}
