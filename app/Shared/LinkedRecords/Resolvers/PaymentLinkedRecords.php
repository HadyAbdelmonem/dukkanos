<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords\Resolvers;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Shared\LinkedRecords\LinkedRecords;
use Illuminate\Support\Facades\Gate;

/**
 * The payment's linked records (F5.10,
 * E5.18): its journal entries, its
 * movements, its allocations' documents,
 * its reversal, the payment it reverses,
 * its split accounts and its party.
 */
final class PaymentLinkedRecords
{
    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null */
    public static function resolve(Business $business, User $user, int|string $id): ?array
    {
        $payment = Payment::query()->where('business_id', $business->getKey())->find($id);

        if ($payment === null) {
            return null;
        }

        $payment->loadMissing(['splits.account', 'allocations']);

        if (! Gate::forUser($user)->allows('view', [Payment::class, $business, $payment])) {
            return null;
        }

        $links = [];

        // The journal entries posted for this payment.
        $entries = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'payment')
            ->where('source_id', $payment->getKey())
            ->get();

        $canViewJournals = Gate::forUser($user)->allows('view', [JournalEntry::class, $business]);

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

        // The movements written for this payment.
        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'payment')
            ->where('source_id', $payment->getKey())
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

        // The documents this payment is allocated to.
        foreach ($payment->allocations as $allocation) {
            if ($allocation->status !== 'active') {
                continue;
            }

            $document = AllocatableDocumentRegistry::resolve($business, $allocation->allocatable_type, $allocation->allocatable_id);

            if ($document === null) {
                $links[] = LinkedRecords::link(
                    $allocation->allocatable_type, $allocation->allocatable_id,
                    trans('linked_records.document'), null, 'missing', null,
                    $allocation->allocated_amount,
                );

                continue;
            }

            $links[] = LinkedRecords::link(
                $allocation->allocatable_type, $allocation->allocatable_id,
                trans('linked_records.document'), $document['document_number'] ?? null, 'posted', null,
                $allocation->allocated_amount,
            );
        }

        // The reversal / the payment this one reverses.
        if ($payment->reversed_by_id !== null) {
            $reversal = Payment::query()->where('business_id', $business->getKey())->find($payment->reversed_by_id);

            if ($reversal !== null) {
                $links[] = LinkedRecords::link(
                    'payment', $reversal->getKey(),
                    trans('linked_records.reversal'), $reversal->document_number, 'reversed',
                    route('businesses.payments.show', [$business, $reversal]),
                    $reversal->total_amount,
                );
            }
        }

        if ($payment->reverses_payment_id !== null) {
            $original = Payment::query()->where('business_id', $business->getKey())->find($payment->reverses_payment_id);

            if ($original !== null) {
                $links[] = LinkedRecords::link(
                    'payment', $original->getKey(),
                    trans('linked_records.original_payment'), $original->document_number, 'reversed',
                    route('businesses.payments.show', [$business, $original]),
                    $original->total_amount,
                );
            }
        }

        // The split accounts (each checked: a user who can see
        // one account must not infer another's balance — the
        // account node carries no balance, only its name).
        foreach ($payment->splits as $split) {
            $account = $split->account;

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

        // The party.
        if ($payment->party_type === 'customer' && $payment->party_id !== null) {
            $party = Customer::query()->where('business_id', $business->getKey())->find($payment->party_id);

            if ($party !== null) {
                if (! Gate::forUser($user)->allows('view', [Customer::class, $business])) {
                    $links[] = LinkedRecords::restricted(
                        'customer', $party->getKey(),
                        trans('linked_records.customer'), $party->code,
                    );
                } else {
                    $links[] = LinkedRecords::link(
                        'customer', $party->getKey(),
                        trans('linked_records.customer'), $party->code, $party->status,
                        route('businesses.parties.customers.show', [$business, $party]),
                    );
                }
            }
        }

        if ($payment->party_type === 'supplier' && $payment->party_id !== null) {
            $party = Supplier::query()->where('business_id', $business->getKey())->find($payment->party_id);

            if ($party !== null) {
                if (! Gate::forUser($user)->allows('view', [Supplier::class, $business])) {
                    $links[] = LinkedRecords::restricted(
                        'supplier', $party->getKey(),
                        trans('linked_records.supplier'), $party->code,
                    );
                } else {
                    $links[] = LinkedRecords::link(
                        'supplier', $party->getKey(),
                        trans('linked_records.supplier'), $party->code, $party->status,
                        route('businesses.parties.suppliers.show', [$business, $party]),
                    );
                }
            }
        }

        return [
            'type' => 'payment',
            'id' => $payment->getKey(),
            'label' => trans('linked_records.payment'),
            'number' => $payment->document_number,
            'status' => $payment->status,
            'url' => route('businesses.payments.show', [$business, $payment]),
            'amount' => $payment->total_amount,
            'links' => $links,
        ];
    }
}
