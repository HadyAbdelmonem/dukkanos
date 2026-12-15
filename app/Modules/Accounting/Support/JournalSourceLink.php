<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Payments\Models\InternalTransfer;

/**
 * Traceability (F4.7, E4.8): from a journal
 * entry, navigate to its source document —
 * and from the source, back to the journal.
 *
 * The resolver only ever returns links to
 * entries of the SAME business (looked up
 * through the tenant scope). A source it does
 * not know returns null, and the page shows a
 * safe status instead of a broken link.
 */
final class JournalSourceLink
{
    /** @return array{label_key: string, url: string}|null */
    public static function for(Business $business, JournalEntry $entry): ?array
    {
        $businessId = (int) $business->getKey();

        // A reversal's source is the original
        // entry it reverses.
        if ($entry->source_type === 'journal_reversal') {
            $original = JournalEntry::query()
                ->where('business_id', $businessId)
                ->find($entry->source_id);

            if ($original === null) {
                return null;
            }

            return [
                'label_key' => 'accounting.source_original_entry',
                'url' => route('businesses.accounting.journals.show', [$business, $original]),
            ];
        }

        // An entry that was reversed links to its
        // reversal.
        if ($entry->status === 'reversed' && $entry->reversed_by_id !== null) {
            $reversal = JournalEntry::query()
                ->where('business_id', $businessId)
                ->find($entry->reversed_by_id);

            if ($reversal !== null) {
                return [
                    'label_key' => 'accounting.source_reversal_entry',
                    'url' => route('businesses.accounting.journals.show', [$business, $reversal]),
                ];
            }
        }

        // The opening balances were posted from
        // the wizard.
        if ($entry->source_type === 'opening_balances') {
            return [
                'label_key' => 'accounting.source_opening_wizard',
                'url' => route('businesses.accounting.opening-balances.create', $business),
            ];
        }

        // A transfer journal links to its transfer
        // (F5.8): the dispatch, receive and fee
        // legs share the transfer as their source.
        if (in_array($entry->source_type, ['internal_transfer_dispatch', 'internal_transfer_receive', 'internal_transfer_fee'], true)) {
            $transfer = InternalTransfer::query()
                ->where('business_id', $businessId)
                ->find($entry->source_id);

            if ($transfer === null) {
                return null;
            }

            return [
                'label_key' => 'accounting.source_internal_transfer',
                'url' => route('businesses.internal-transfers.show', [$business, $transfer]),
            ];
        }

        // A manual journal IS its own source
        // document, and any future source type
        // has no link until its module registers
        // one — the page shows the safe status.
        return null;
    }
}
