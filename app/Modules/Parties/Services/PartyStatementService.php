<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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

        $baseCurrency = $business->base_currency;
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();
        $running = BigDecimal::of($party->opening_balance);
        $currencyTotals = [];
        $entries = [];
        $newCurrency = static fn (BigDecimal $closing): array => [
            'charges' => BigDecimal::zero(),
            'payments' => BigDecimal::zero(),
            'closing' => $closing,
        ];
        $currencyTotals[$baseCurrency] = $newCurrency($running);

        $add = static function (string $at, string $type, ?string $number, string $amount, string $currency, bool $increases, bool $debit) use (&$entries): void {
            $entries[] = compact('at', 'type', 'number', 'amount', 'currency', 'increases', 'debit');
        };

        // Sales statements display the actual documents, not the allocatable
        // totals (which have already netted returns and invoice offsets).
        $sales = collect();
        if ($partyType === 'customer') {
            $sales = SalesInvoice::query()
                ->where('business_id', $business->getKey())
                ->where('customer_id', $partyId)
                ->whereIn('status', [SalesInvoice::STATUS_POSTED, SalesInvoice::STATUS_CANCELLED])
                ->whereNotNull('posted_at')
                ->where('posted_at', '<=', $to->endOfDay())
                ->orderBy('posted_at')->orderBy('id')->get()->keyBy('id');
        }

        foreach (AllocatableDocumentRegistry::listForParty($business, $partyType, $partyId) as $document) {
            if ($partyType === 'customer' && $document['type'] === 'sales_invoice' && $sales->has($document['id'])) {
                continue;
            }

            $add(CarbonImmutable::parse($document['issued_at'])->toDateTimeString(), 'document', $document['document_number'], $document['total'], $document['currency'], true, $partyType === 'customer');
        }

        if ($partyType === 'customer') {
            $returns = $this->postedSalesReturns($business, $partyId, $to);
            foreach ($sales as $invoice) {
                $add($invoice->posted_at->toDateTimeString(), 'document', $invoice->document_number, $invoice->total_amount, $invoice->currency, true, true);

                if ($invoice->status === SalesInvoice::STATUS_CANCELLED && $invoice->cancelled_at !== null) {
                    // The action reversed only the part the linked returns had
                    // not returned yet. Offsets merely allocate a credit to a
                    // different invoice and never change the customer total.
                    $remaining = BigDecimal::of($invoice->total_amount);
                    foreach ($returns->where('sales_invoice_id', $invoice->id) as $return) {
                        if ($return->posted_at->lessThanOrEqualTo($invoice->cancelled_at)) {
                            $remaining = $remaining->minus($return->total_amount);
                        }
                    }
                    if ($remaining->isPositive()) {
                        $add($invoice->cancelled_at->toDateTimeString(), 'document_cancelled', $invoice->document_number, (string) $remaining, $invoice->currency, false, false);
                    }
                }
            }
            foreach ($returns as $return) {
                $add($return->posted_at->toDateTimeString(), 'sales_return', $return->document_number, $return->total_amount, $return->currency, false, false);
            }
        }

        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', $partyType)
            ->where('party_id', $partyId)
            // A reversed original is still a historical cash event; its
            // posted reversal is the opposite event on the later date.
            ->where(function ($query): void {
                $query->where('status', Payment::STATUS_POSTED)
                    ->orWhere(fn ($original) => $original->where('status', Payment::STATUS_REVERSED)->whereNotNull('reversed_by_id'));
            })
            ->where('created_at', '<=', $to->endOfDay())
            ->orderBy('created_at')->orderBy('id')->get();
        foreach ($payments as $payment) {
            $receipt = $payment->payment_type === Payment::TYPE_RECEIPT;
            $increases = $partyType === 'customer' ? ! $receipt : $receipt;
            $type = match (true) {
                $payment->reverses_payment_id !== null => 'payment_reversal',
                $increases && $partyType === 'customer' => 'refund',
                default => 'payment',
            };
            $add($payment->created_at->toDateTimeString(), $type, $payment->document_number, $payment->total_amount, $payment->currency, $increases, ! $receipt);
        }

        usort($entries, static fn (array $a, array $b): int => strcmp($a['at'], $b['at']));
        $lines = [];
        $opening = $running;
        foreach ($entries as $entry) {
            $date = substr($entry['at'], 0, 10);
            if ($date > $toDate) {
                break;
            }
            $amount = BigDecimal::of($entry['amount']);
            $currency = $entry['currency'];
            $currencyTotals[$currency] ??= $newCurrency(BigDecimal::zero());
            $delta = $entry['increases'] ? $amount : $amount->negated();
            $running = $running->plus($delta);
            $currencyTotals[$currency]['closing'] = $currencyTotals[$currency]['closing']->plus($delta);
            if ($date < $fromDate) {
                $opening = $running;

                continue;
            }
            $bucket = $entry['increases'] ? 'charges' : 'payments';
            $currencyTotals[$currency][$bucket] = $currencyTotals[$currency][$bucket]->plus($amount);
            $value = (string) $amount->toScale(4);
            $lines[] = $this->line($date, $entry['type'], $entry['number'], $entry['debit'] ? $value : '0.0000', $entry['debit'] ? '0.0000' : $value, $currency, $running);
        }
        $openingDate = $party->created_at->toDateString();
        if ($openingDate < $fromDate || $openingDate > $toDate) {
            $openingDate = $fromDate;
        }
        $openingValue = (string) $opening->toScale(4);
        array_unshift($lines, $this->line($openingDate, 'opening_balance', null, $partyType === 'customer' ? $openingValue : '0.0000', $partyType === 'supplier' ? $openingValue : '0.0000', $baseCurrency, $opening));

        return [
            'party' => [
                'name' => $party->name,
                'code' => $party->code,
                'opening_balance' => $party->opening_balance,
            ],
            'opening_balance' => $openingValue,
            'lines' => $lines,
            'closing_balance' => (string) $running->toScale(4),
            'currency_balances' => collect($currencyTotals)->map(fn (array $row, string $currency): array => [
                'currency' => $currency,
                'charges' => (string) $row['charges']->toScale(4),
                'payments' => (string) $row['payments']->toScale(4),
                'closing' => (string) $row['closing']->toScale(4),
            ])->values()->all(),
        ];
    }

    /** @return Collection<int, SalesReturn> */
    private function postedSalesReturns(Business $business, int $customer, CarbonImmutable $to): Collection
    {
        return SalesReturn::query()
            ->join('journal_entries', function ($join): void {
                $join->on('journal_entries.source_id', '=', 'sales_returns.id')
                    ->on('journal_entries.business_id', '=', 'sales_returns.business_id')
                    ->where('journal_entries.source_type', 'sales_return');
            })
            ->where('sales_returns.business_id', $business->getKey())
            ->where('sales_returns.customer_id', $customer)
            ->where('sales_returns.status', SalesReturn::STATUS_POSTED)
            ->where('journal_entries.status', JournalEntry::STATUS_POSTED)
            ->where('journal_entries.created_at', '<=', $to->endOfDay())
            ->orderBy('journal_entries.created_at')->orderBy('sales_returns.id')
            ->withCasts(['posted_at' => 'datetime'])
            ->get(['sales_returns.*', 'journal_entries.created_at as posted_at', 'journal_entries.currency']);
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
