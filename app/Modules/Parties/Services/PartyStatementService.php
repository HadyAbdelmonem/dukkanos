<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Builds a party statement (F5.9, E5.12):
 * the opening balance, the registry
 * documents (charges) and the payments,
 * in date order, each with a running
 * balance. The closing balance must equal
 * opening + charges − receipts (customers)
 * or opening + payments − charges
 * (suppliers) — the reconciliation the
 * Phase 5 gate checks.
 */
final class PartyStatementService
{
    /**
     * @param  string  $partyType  'customer' or 'supplier'.
     * @return array{party: array{name: string, code: string, opening_balance: string}, opening_balance: string, lines: list<array{date: string, type: string, number: string|null, debit: string, credit: string, currency: string, running_balance: string}>, closing_balance: string, currency_balances: list<array{currency: string, charges: string, payments: string, closing: string}>}
     */
    public function forParty(Business $business, string $partyType, int $partyId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $party = $this->partyFor($business, $partyType, $partyId);

        $lines = [];
        $running = BigDecimal::of($party->opening_balance);

        // F14.2: the per-currency closings — the truth for a party
        // with documents in more than one currency. The legacy
        // single running balance below is unchanged.
        $baseCurrency = $business->base_currency;
        $currencyTotals = [];

        $currencyTotals[$baseCurrency] = [
            'currency' => $baseCurrency,
            'charges' => BigDecimal::zero(),
            'payments' => BigDecimal::zero(),
            'closing' => BigDecimal::of($party->opening_balance),
        ];

        // The opening balance is the first line, dated at creation.
        $lines[] = $this->line(
            $party->created_at->toDateString(),
            'opening_balance',
            null,
            $partyType === 'customer' ? $party->opening_balance : '0.0000',
            $partyType === 'supplier' ? $party->opening_balance : '0.0000',
            $baseCurrency,
            $running,
        );

        // Charges: the registry documents for this party.
        foreach (AllocatableDocumentRegistry::listForParty($business, $partyType, $partyId) as $document) {
            $issued = CarbonImmutable::parse($document['issued_at']);

            // The range is calendar dates (callers pass dates,
            // e.g. ?to=2026-12-02). Comparing timestamps would
            // drop every document issued after midnight on the
            // `to` day — found by F12.3's statement test.
            if ($issued->toDateString() < $from->toDateString() || $issued->toDateString() > $to->toDateString()) {
                continue;
            }

            $amount = BigDecimal::of($document['total']);
            // A charge increases what is owed: for a customer it is
            // a debit (they owe us more); for a supplier it is a
            // credit (we owe them more).
            $running = $running->plus($amount);

            $currency = $document['currency'];
            $currencyTotals[$currency] ??= [
                'currency' => $currency,
                'charges' => BigDecimal::zero(),
                'payments' => BigDecimal::zero(),
                'closing' => BigDecimal::zero(),
            ];
            $currencyTotals[$currency]['charges'] = $currencyTotals[$currency]['charges']->plus($amount);
            $currencyTotals[$currency]['closing'] = $currencyTotals[$currency]['closing']->plus($amount);

            $lines[] = $this->line(
                $issued->toDateString(),
                'document',
                $document['document_number'],
                $partyType === 'customer' ? (string) $amount->toScale(4) : '0.0000',
                $partyType === 'supplier' ? (string) $amount->toScale(4) : '0.0000',
                $currency,
                $running,
            );
        }

        // Payments: receipts credit a customer, payments debit a
        // supplier. Only posted payments count.
        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', $partyType)
            ->where('party_id', $partyId)
            ->where('status', Payment::STATUS_POSTED)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($payments as $payment) {
            $amount = BigDecimal::of($payment->total_amount);

            // A payment decreases what is owed: a receipt from a
            // customer is a credit (they owe less); a payment to a
            // supplier is a debit (we owe less).
            $running = $running->minus($amount);

            $currency = $payment->currency;
            $currencyTotals[$currency] ??= [
                'currency' => $currency,
                'charges' => BigDecimal::zero(),
                'payments' => BigDecimal::zero(),
                'closing' => BigDecimal::zero(),
            ];
            $currencyTotals[$currency]['payments'] = $currencyTotals[$currency]['payments']->plus($amount);
            $currencyTotals[$currency]['closing'] = $currencyTotals[$currency]['closing']->minus($amount);

            if ($payment->payment_type === Payment::TYPE_RECEIPT) {
                $debit = '0.0000';
                $credit = (string) $amount->toScale(4);
            } else {
                $debit = (string) $amount->toScale(4);
                $credit = '0.0000';
            }

            $lines[] = $this->line(
                $payment->created_at->toDateString(),
                'payment',
                $payment->document_number,
                $debit,
                $credit,
                $currency,
                $running,
            );
        }

        // The lines are already in date order within each source;
        // sort the whole set by date, keeping the opening line first.
        $opening = array_shift($lines);
        usort($lines, fn (array $a, array $b) => strcmp($a['date'], $b['date']));
        array_unshift($lines, $opening);

        // Recompute the running balance in the final order. The
        // balance is always "what is owed": a charge increases it
        // and a payment decreases it, whichever side of the
        // debit/credit columns the charge sits on — so the
        // recompute uses the line TYPE, not the columns: a
        // document adds, a payment subtracts.
        $running = BigDecimal::of($party->opening_balance);

        foreach ($lines as $index => $line) {
            if ($index === 0) {
                continue;
            }

            $running = $line['type'] === 'document'
                ? $running->plus(BigDecimal::of($line['debit'])->plus(BigDecimal::of($line['credit'])))
                : $running->minus(BigDecimal::of($line['debit'])->plus(BigDecimal::of($line['credit'])));
            $lines[$index]['running_balance'] = (string) $running->toScale(4);
        }

        return [
            'party' => [
                'name' => $party->name,
                'code' => $party->code,
                'opening_balance' => $party->opening_balance,
            ],
            'opening_balance' => $party->opening_balance,
            'lines' => $lines,
            'closing_balance' => (string) $running->toScale(4),
            'currency_balances' => array_values(array_map(
                fn (array $row): array => [
                    'currency' => $row['currency'],
                    'charges' => (string) $row['charges']->toScale(4),
                    'payments' => (string) $row['payments']->toScale(4),
                    'closing' => (string) $row['closing']->toScale(4),
                ],
                $currencyTotals,
            )),
        ];
    }

    private function partyFor(Business $business, string $partyType, int $partyId): Customer|Supplier
    {
        $model = match ($partyType) {
            'customer' => Customer::query()->where('business_id', $business->getKey())->find($partyId),
            'supplier' => Supplier::query()->where('business_id', $business->getKey())->find($partyId),
            default => throw ValidationException::withMessages([
                'party_type' => trans('statements.party_type_unknown'),
            ]),
        };

        if ($model === null) {
            throw ValidationException::withMessages([
                'party_id' => trans('statements.party_not_found'),
            ]);
        }

        return $model;
    }

    /** @return array{date: string, type: string, number: string|null, debit: string, credit: string, currency: string, running_balance: string} */
    private function line(string $date, string $type, ?string $number, string $debit, string $credit, string $currency, BigDecimal $running): array
    {
        return [
            'date' => $date,
            'type' => $type,
            'number' => $number,
            'debit' => $debit,
            'credit' => $credit,
            'currency' => $currency,
            'running_balance' => (string) $running->toScale(4),
        ];
    }
}
