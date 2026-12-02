<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * A party's linked records (F5.10,
 * E5.18): its payments, its opening
 * journal, and its statement page.
 */
final class PartyLinkedRecords
{
    /** @param  string  $type  'customer' or 'supplier'. */
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolveFor(Business $business, User $user, string $type, int|string $id): ?array
    {
        $party = match ($type) {
            'customer' => Customer::query()->where('business_id', $business->getKey())->find($id),
            'supplier' => Supplier::query()->where('business_id', $business->getKey())->find($id),
            default => null,
        };

        if ($party === null) {
            return null;
        }

        $policyModel = $type === 'customer' ? Customer::class : Supplier::class;

        if (! Gate::forUser($user)->allows('view', [$policyModel, $business])) {
            return null;
        }

        $links = [];

        // The statement page.
        $links[] = LinkedRecords::link(
            'statement', $party->getKey(),
            trans('linked_records.statement'), $party->code, $party->status,
            route('businesses.parties.statement.show', [$business, $type, $party]),
        );

        // The opening journal.
        $sourceType = $type === 'customer' ? 'customer_opening' : 'supplier_opening';
        $opening = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', $sourceType)
            ->where('source_id', $party->getKey())
            ->first();

        if ($opening !== null) {
            $links[] = LinkedRecords::link(
                'journal_entry', $opening->getKey(),
                trans('linked_records.opening_entry'), $opening->document_number, $opening->status,
                route('businesses.accounting.journals.show', [$business, $opening]),
            );
        }

        // The payments.
        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', $type)
            ->where('party_id', $party->getKey())
            ->where('status', Payment::STATUS_POSTED)
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        foreach ($payments as $payment) {
            $links[] = LinkedRecords::link(
                'payment', $payment->getKey(),
                trans('linked_records.payment'), $payment->document_number, $payment->status,
                route('businesses.payments.show', [$business, $payment]),
                $payment->total_amount,
            );
        }

        $showRoute = $type === 'customer'
            ? 'businesses.parties.customers.show'
            : 'businesses.parties.suppliers.show';

        return [
            'type' => $type,
            'id' => $party->getKey(),
            'label' => trans("linked_records.{$type}"),
            'number' => $party->code,
            'status' => $party->status,
            'url' => route($showRoute, [$business, $party]),
            'amount' => $party->opening_balance,
            'links' => $links,
        ];
    }
}
