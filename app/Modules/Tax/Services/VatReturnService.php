<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Catalog\Support\TaxRateResolver;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\PurchaseReturnLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Tax\Models\VatReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * The VAT return computation (F13.1). Two independent sources
 * are compared:
 *
 * - the SUB-LEDGER: the documents' tax amounts and their tax
 *   event dates (invoices use posted_at; returns use their
 *   posting journal's date — a draft created in December and
 *   posted in January is a January tax event; expenses use
 *   incurred_at; cancelled sales invoices use cancelled_at
 *   as negative output);
 * - the GL: the journal lines on the vat_input (1510) /
 *   vat_output (2410) accounts, summed exactly like the F11
 *   trial balance (base_debit/base_credit, entries created in
 *   the period, status posted).
 *
 * A difference is flagged, never hidden: the journal lines on
 * the VAT accounts that no document in the period accounts
 * for are listed as unmatched. A backdated expense (incurred
 * in January, entered in February) creates a timing
 * difference between the two months — listed, not smoothed.
 *
 * The rate breakdown groups each document's tax under the
 * rate in force at its event date (one rate per business per
 * date, and the exempt/zero-rated lines contribute 0 tax, so
 * the whole tax_amount belongs to that rate). No rate is
 * hardcoded anywhere.
 */
final class VatReturnService
{
    public function __construct(
        private readonly TaxRateResolver $rates,
    ) {}

    /** @return array<string, mixed> */
    public function compute(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $businessId = (int) $business->getKey();

        $output = $this->outputSubledger($business, $start, $end);
        $input = $this->inputSubledger($business, $start, $end);
        $gl = $this->glTotals($business, $start, $end);
        $carriedIn = $this->carriedForwardIn($business, $start);
        $classBreakdown = $this->classBreakdown($business, $start, $end);

        $outputTotal = BigDecimal::of($output['total']);
        $inputTotal = BigDecimal::of($input['total']);
        $carriedInValue = BigDecimal::of($carriedIn);

        $netPayable = $outputTotal->minus($inputTotal)->minus($carriedInValue);
        $carriedOut = BigDecimal::zero();

        if ($netPayable->isNegative()) {
            $carriedOut = $netPayable->abs();
            $netPayable = BigDecimal::zero();
        }

        $outputDifference = BigDecimal::of($gl['output'])->minus($outputTotal);
        $inputDifference = BigDecimal::of($gl['input'])->minus($inputTotal);

        $unmatched = $this->unmatchedGlLines($business, $start, $end, $output, $input);

        return [
            'period_start' => $start->format('Y-m-d'),
            'period_end' => $end->format('Y-m-d'),
            'due_date' => $this->dueDate($end),
            'vat_enabled' => (bool) ($business->settings()->first()->vat_enabled ?? false),
            'output' => $output,
            'input' => $input,
            'class_breakdown' => $classBreakdown,
            'carried_forward_in' => (string) $carriedInValue->toScale(4),
            'carried_forward_out' => (string) $carriedOut->toScale(4),
            'net_payable' => (string) $netPayable->toScale(4),
            'gl' => $gl,
            'differences' => [
                'output' => (string) $outputDifference->toScale(4),
                'input' => (string) $inputDifference->toScale(4),
            ],
            'reconciled' => $outputDifference->abs()->isLessThanOrEqualTo('0.01')
                && $inputDifference->abs()->isLessThanOrEqualTo('0.01'),
            'unmatched_gl_lines' => $unmatched,
        ];
    }

    /** @return array{total: string, by_source: array<string, string>, by_rate: list<array{rate: string|null, label: string, net: string, tax: string}>, documents: array<string, list<array<string, mixed>>>} */
    private function outputSubledger(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $bySource = [
            'sales_invoices' => BigDecimal::zero(),
            'sales_returns' => BigDecimal::zero(),
            'sales_cancellations' => BigDecimal::zero(),
        ];
        /** @var array<string, array{rate: string|null, label: string, net: string, tax: string}> $byRate */
        $byRate = [];
        $documents = [
            'sales_invoices' => [],
            'sales_returns' => [],
            'sales_cancellations' => [],
        ];

        // A cancelled invoice still posted: its output tax was a real
        // event in the period it was posted, and the cancellation adds the
        // negative in the period it was cancelled (below). Filtering to
        // POSTED only dropped the positive side and left the GL's reversal
        // unmatched forever.
        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->whereIn('status', [SalesInvoice::STATUS_POSTED, SalesInvoice::STATUS_CANCELLED])
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end)
            ->orderBy('id')
            ->get();

        foreach ($invoices as $invoice) {
            $tax = BigDecimal::of((string) $invoice->tax_amount);
            $net = BigDecimal::of((string) $invoice->subtotal_amount);
            $date = CarbonImmutable::instance($invoice->posted_at);

            $bySource['sales_invoices'] = $bySource['sales_invoices']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, $date, $tax, $net));
            $documents['sales_invoices'][] = $this->documentRow((int) $invoice->getKey(), (string) $invoice->document_number, $date, $net, $tax);
        }

        foreach ($this->postedReturns($business, $start, $end, 'sales_return', SalesReturn::class) as $row) {
            /** @var SalesReturn $return */
            $return = $row['document'];
            $tax = BigDecimal::of((string) $return->tax_amount)->negated();
            $net = BigDecimal::of((string) $return->subtotal_amount)->negated();
            $date = $row['date'];

            $bySource['sales_returns'] = $bySource['sales_returns']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, $date, $tax, $net));
            $documents['sales_returns'][] = $this->documentRow((int) $return->getKey(), (string) $return->document_number, $date, $net, $tax);
        }

        foreach ($this->cancellationsInPeriod($business, $start, $end, SalesInvoice::class) as $invoice) {
            $tax = BigDecimal::of((string) $invoice->tax_amount)->negated();
            $net = BigDecimal::of((string) $invoice->subtotal_amount)->negated();
            foreach ($this->returnsForCancellation($invoice) as $return) {
                $tax = $tax->plus(BigDecimal::of((string) $return->tax_amount));
                $net = $net->plus(BigDecimal::of((string) $return->subtotal_amount));
            }
            $date = CarbonImmutable::instance($invoice->cancelled_at);

            $bySource['sales_cancellations'] = $bySource['sales_cancellations']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, CarbonImmutable::instance($invoice->posted_at), $tax, $net));
            $documents['sales_cancellations'][] = $this->documentRow((int) $invoice->getKey(), (string) $invoice->document_number, $date, $net, $tax);
        }

        return [
            'total' => (string) $bySource['sales_invoices']->plus($bySource['sales_returns'])->plus($bySource['sales_cancellations'])->toScale(4),
            'by_source' => array_map(fn (BigDecimal $v): string => (string) $v->toScale(4), $bySource),
            'by_rate' => array_values($byRate),
            'documents' => $documents,
        ];
    }

    /** @return array{total: string, by_source: array<string, string>, by_rate: list<array{rate: string|null, label: string, net: string, tax: string}>, documents: array<string, list<array<string, mixed>>>} */
    private function inputSubledger(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $bySource = [
            'purchase_invoices' => BigDecimal::zero(),
            'purchase_returns' => BigDecimal::zero(),
            'purchase_cancellations' => BigDecimal::zero(),
            'expenses' => BigDecimal::zero(),
            'expense_cancellations' => BigDecimal::zero(),
        ];
        /** @var array<string, array{rate: string|null, label: string, net: string, tax: string}> $byRate */
        $byRate = [];
        $documents = [
            'purchase_invoices' => [],
            'purchase_returns' => [],
            'purchase_cancellations' => [],
            'expenses' => [],
            'expense_cancellations' => [],
        ];

        $purchases = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->whereIn('status', [PurchaseInvoice::STATUS_POSTED, PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL])
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end)
            ->with('lines')
            ->orderBy('id')
            ->get();

        foreach ($purchases as $invoice) {
            [$net, $tax] = $this->purchaseAmounts($invoice->lines);

            $date = CarbonImmutable::instance($invoice->posted_at);

            $bySource['purchase_invoices'] = $bySource['purchase_invoices']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, $date, $tax, $net));
            $documents['purchase_invoices'][] = $this->documentRow((int) $invoice->getKey(), (string) $invoice->document_number, $date, $net, $tax);
        }

        foreach ($this->postedReturns($business, $start, $end, 'purchase_return', PurchaseReturn::class) as $row) {
            /** @var PurchaseReturn $return */
            $return = $row['document'];
            [$net, $tax] = $this->purchaseAmounts($return->lines);
            $tax = $tax->negated();
            $net = $net->negated();
            $date = $row['date'];

            $bySource['purchase_returns'] = $bySource['purchase_returns']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, $date, $tax, $net));
            $documents['purchase_returns'][] = $this->documentRow((int) $return->getKey(), (string) $return->document_number, $date, $net, $tax);
        }

        foreach ($this->cancellationsInPeriod($business, $start, $end, PurchaseInvoice::class) as $invoice) {
            [$net, $tax] = $this->purchaseAmounts($invoice->lines);
            $net = $net->negated();
            $tax = $tax->negated();
            foreach ($this->returnsForCancellation($invoice) as $return) {
                [$returnedNet, $returnedTax] = $this->purchaseAmounts($return->lines);
                $net = $net->plus($returnedNet);
                $tax = $tax->plus($returnedTax);
            }

            $date = CarbonImmutable::instance($invoice->cancelled_at);
            $bySource['purchase_cancellations'] = $bySource['purchase_cancellations']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, CarbonImmutable::instance($invoice->posted_at), $tax, $net));
            $documents['purchase_cancellations'][] = $this->documentRow((int) $invoice->getKey(), (string) $invoice->document_number, $date, $net, $tax);
        }

        $expenses = Expense::query()
            ->where('business_id', $business->getKey())
            ->where('status', '!=', Expense::STATUS_CANCELLED)
            ->where('tax_amount', '>', '0')
            ->where('incurred_at', '>=', $start)
            ->where('incurred_at', '<', $end)
            ->orderBy('id')
            ->get();

        foreach ($expenses as $expense) {
            $tax = BigDecimal::of((string) $expense->tax_amount);
            $net = BigDecimal::of((string) $expense->total_amount)->minus($tax);
            $date = CarbonImmutable::instance($expense->incurred_at);

            $bySource['expenses'] = $bySource['expenses']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, $date, $tax, $net));
            $documents['expenses'][] = $this->documentRow((int) $expense->getKey(), (string) $expense->expense_number, $date, $net, $tax);
        }

        // A cancelled expense reverses its input VAT in the
        // cancellation period (like a sales cancellation).
        $cancelled = Expense::query()
            ->where('business_id', $business->getKey())
            ->where('status', Expense::STATUS_CANCELLED)
            ->where('tax_amount', '>', '0')
            ->where('cancelled_at', '>=', $start)
            ->where('cancelled_at', '<', $end)
            ->orderBy('id')
            ->get();

        foreach ($cancelled as $expense) {
            $tax = BigDecimal::of((string) $expense->tax_amount)->negated();
            $net = BigDecimal::of((string) $expense->total_amount)->minus(BigDecimal::of((string) $expense->tax_amount))->negated();
            $date = CarbonImmutable::instance($expense->cancelled_at);

            $bySource['expense_cancellations'] = $bySource['expense_cancellations']->plus($tax);
            $this->addToRate($byRate, $this->rateBucket($business, $date, $tax, $net));
            $documents['expense_cancellations'][] = $this->documentRow((int) $expense->getKey(), (string) $expense->expense_number, $date, $net, $tax);
        }

        return [
            'total' => (string) $bySource['purchase_invoices']->plus($bySource['purchase_returns'])->plus($bySource['purchase_cancellations'])->plus($bySource['expenses'])->plus($bySource['expense_cancellations'])->toScale(4),
            'by_source' => array_map(fn (BigDecimal $v): string => (string) $v->toScale(4), $bySource),
            'by_rate' => array_values($byRate),
            'documents' => $documents,
        ];
    }

    /**
     * @template TLine of PurchaseInvoiceLine|PurchaseReturnLine
     *
     * @param  Collection<int, TLine>  $lines
     * @return array{BigDecimal, BigDecimal}
     */
    private function purchaseAmounts(Collection $lines): array
    {
        $net = BigDecimal::zero();
        $tax = BigDecimal::zero();
        foreach ($lines as $line) {
            $lineTax = BigDecimal::of((string) $line->tax_amount);
            $tax = $tax->plus($lineTax);
            $net = $net->plus(BigDecimal::of((string) $line->line_total))->minus($lineTax);
            if ($line instanceof PurchaseInvoiceLine) {
                $net = $net->minus(BigDecimal::of((string) $line->allocated_freight_amount));
            }
        }

        return [$net, $tax];
    }

    /**
     * @template TInvoice of SalesInvoice|PurchaseInvoice
     *
     * @param  class-string<TInvoice>  $class
     * @return Collection<int, TInvoice>
     */
    private function cancellationsInPeriod(Business $business, CarbonImmutable $start, CarbonImmutable $end, string $class): Collection
    {
        /** @var Collection<int, TInvoice> $cancelled */
        $cancelled = $class::query()
            ->where('business_id', $business->getKey())
            ->where('status', $class === SalesInvoice::class ? SalesInvoice::STATUS_CANCELLED : PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL)
            ->whereNotNull('posted_at')
            ->where('cancelled_at', '>=', $start)
            ->where('cancelled_at', '<', $end)
            ->with('lines.product')
            ->orderBy('id')
            ->get();

        return $cancelled;
    }

    /**
     * @template TInvoice of SalesInvoice|PurchaseInvoice
     *
     * @param  TInvoice  $invoice
     * @return Collection<int, (TInvoice is SalesInvoice ? SalesReturn : PurchaseReturn)>
     */
    private function returnsForCancellation(SalesInvoice|PurchaseInvoice $invoice): Collection
    {
        $sales = $invoice instanceof SalesInvoice;
        $class = $sales ? SalesReturn::class : PurchaseReturn::class;
        $query = $class::query()
            ->where('business_id', $invoice->business_id)
            ->where($sales ? 'sales_invoice_id' : 'purchase_invoice_id', $invoice->getKey())
            ->where('status', $class::STATUS_POSTED)
            ->with('lines.product');

        // Purchasing reverses the original GL effect net of return postings.
        if (! $sales) {
            $query->whereIn('id', JournalEntry::query()
                ->where('business_id', $invoice->business_id)
                ->where('source_type', 'purchase_return')
                ->select('source_id'));
        }

        /** @var Collection<int, (TInvoice is SalesInvoice ? SalesReturn : PurchaseReturn)> $returns */
        $returns = $query->get();

        return $returns;
    }

    /**
     * Posted returns with their POSTING date: the journal entry
     * (source_type + source_id) is the posting event, not the
     * creation date — a draft created in December and posted
     * in January is a January tax event.
     *
     * @param  class-string<SalesReturn|PurchaseReturn>  $class
     * @return list<array{document: SalesReturn|PurchaseReturn, date: CarbonImmutable}>
     */
    private function postedReturns(Business $business, CarbonImmutable $start, CarbonImmutable $end, string $sourceType, string $class): array
    {
        $returns = $class::query()
            ->where('business_id', $business->getKey())
            ->where('status', $class::STATUS_POSTED)
            ->with('lines')
            ->orderBy('id')
            ->get();

        if ($returns->isEmpty()) {
            return [];
        }

        $dates = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', $sourceType)
            ->whereIn('source_id', $returns->map(fn ($r) => $r->getKey())->all())
            ->pluck('created_at', 'source_id');

        $rows = [];

        foreach ($returns as $return) {
            $postedAt = $dates->get($return->getKey());

            if ($postedAt === null) {
                continue;
            }

            $date = CarbonImmutable::instance($postedAt);

            if ($date->greaterThanOrEqualTo($start) && $date->lessThan($end)) {
                $rows[] = ['document' => $return, 'date' => $date];
            }
        }

        return $rows;
    }

    /**
     * The rate bucket for one document: the rate in force at
     * its event date. A taxed document belongs to that rate
     * (its tax is entirely from standard lines); an untaxed
     * document with a rate in force is exempt/zero-rated; an
     * untaxed document with no rate in force has no rate.
     *
     * @return array{rate: string|null, label: string, net: string, tax: string}
     */
    private function rateBucket(Business $business, CarbonImmutable $date, BigDecimal $tax, BigDecimal $net): array
    {
        $rate = $this->rates->rateFor($business, $date);

        if ($rate === null) {
            return ['rate' => null, 'label' => 'no_rate', 'net' => (string) $net->toScale(4), 'tax' => (string) $tax->toScale(4)];
        }

        if ($tax->isZero()) {
            return ['rate' => (string) $rate->rate, 'label' => 'exempt', 'net' => (string) $net->toScale(4), 'tax' => '0.0000'];
        }

        // The taxable net is exact: tax / rate (the stored tax
        // was computed on it). The header net can include exempt
        // lines, so it must not be attributed to the rate.
        $rateValue = BigDecimal::of((string) $rate->rate)->dividedBy('100', 8, RoundingMode::HalfUp);
        $taxableNet = $tax->dividedBy($rateValue, 4, RoundingMode::HalfUp);

        return ['rate' => (string) $rate->rate, 'label' => 'taxed', 'net' => (string) $taxableNet, 'tax' => (string) $tax->toScale(4)];
    }

    /**
     * @param  array<string, array{rate: string|null, label: string, net: string, tax: string}>  $byRate
     * @param  array{rate: string|null, label: string, net: string, tax: string}  $bucket
     */
    private function addToRate(array &$byRate, array $bucket): void
    {
        $key = ($bucket['rate'] ?? 'none').'|'.$bucket['label'];

        if (! isset($byRate[$key])) {
            $byRate[$key] = $bucket;

            return;
        }

        $byRate[$key]['net'] = (string) BigDecimal::of($byRate[$key]['net'])->plus(BigDecimal::of($bucket['net']))->toScale(4);
        $byRate[$key]['tax'] = (string) BigDecimal::of($byRate[$key]['tax'])->plus(BigDecimal::of($bucket['tax']))->toScale(4);
    }

    /** @return array{output: string, input: string} */
    /**
     * The exempt / zero-rated NET breakdown (F13.5 — the F13.1
     * residual). The same documents and the same event dates
     * as the output/input subledgers, read line by line: the
     * net per tax class, for output and input. A line's class
     * comes from its snapshot; a line with NO snapshot (an old
     * line, created before the snapshot existed) falls back
     * to the product's CURRENT tax class and the whole
     * breakdown is flagged `estimated` — the class may have
     * changed since the line was posted, so the numbers are
     * an estimate, not a fact. Expenses have no lines: their
     * net is reported as `unclassified` (incomplete data,
     * clearly identified).
     *
     * @return array{output: array<string, array{net: string, tax: string}>, input: array<string, array{net: string, tax: string}>, estimated: bool, estimated_lines: int, unclassified_lines: int}
     */
    private function classBreakdown(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $classes = ['standard', 'exempt', 'zero_rated', 'unclassified'];
        $output = [];
        $input = [];

        foreach ($classes as $class) {
            $output[$class] = ['net' => BigDecimal::zero(), 'tax' => BigDecimal::zero()];
            $input[$class] = ['net' => BigDecimal::zero(), 'tax' => BigDecimal::zero()];
        }

        $estimated = false;
        $estimatedLines = 0;
        $unclassifiedLines = 0;

        /** @var Closure(string, BigDecimal, BigDecimal, string): void $add */
        $add = function (string $side, BigDecimal $net, BigDecimal $tax, string $class) use (&$output, &$input): void {
            if ($side === 'output') {
                $output[$class]['net'] = $output[$class]['net']->plus($net);
                $output[$class]['tax'] = $output[$class]['tax']->plus($tax);
            } else {
                $input[$class]['net'] = $input[$class]['net']->plus($net);
                $input[$class]['tax'] = $input[$class]['tax']->plus($tax);
            }
        };

        /** @var Closure(SalesInvoiceLine|PurchaseInvoiceLine|SalesReturnLine|PurchaseReturnLine, string): array{class: 'exempt'|'standard'|'unclassified'|'zero_rated', estimated: bool} $classOf */
        $classOf = function (SalesInvoiceLine|PurchaseInvoiceLine|SalesReturnLine|PurchaseReturnLine $line, string $fallbackClass) use ($classes, &$estimated, &$estimatedLines): array {
            $snapshot = $line->tax_class ?? null;

            if (is_string($snapshot) && $snapshot !== '' && in_array($snapshot, $classes, true)) {
                return ['class' => $snapshot, 'estimated' => false];
            }

            $estimated = true;
            $estimatedLines++;

            return ['class' => in_array($fallbackClass, $classes, true) ? $fallbackClass : 'unclassified', 'estimated' => true];
        };

        foreach ([
            ['output', SalesInvoice::class, [SalesInvoice::STATUS_POSTED, SalesInvoice::STATUS_CANCELLED], 'sales_return', SalesReturn::class],
            ['input', PurchaseInvoice::class, [PurchaseInvoice::STATUS_POSTED, PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL], 'purchase_return', PurchaseReturn::class],
        ] as [$side, $invoiceClass, $statuses, $returnSource, $returnClass]) {
            $addLines = function (Collection $lines, int $sign) use ($side, $classOf, $add): void {
                foreach ($lines as $line) {
                    $tax = BigDecimal::of((string) $line->tax_amount);
                    $net = BigDecimal::of((string) $line->line_total)->minus($tax);
                    if ($line instanceof PurchaseInvoiceLine) {
                        $net = $net->minus(BigDecimal::of((string) $line->allocated_freight_amount));
                    }
                    $resolved = $classOf($line, $line->product->tax_class ?? 'unclassified');
                    $add($side, $net->multipliedBy($sign), $tax->multipliedBy($sign), $resolved['class']);
                }
            };

            $invoices = $invoiceClass::query()
                ->where('business_id', $business->getKey())
                ->whereIn('status', $statuses)
                ->where('posted_at', '>=', $start)
                ->where('posted_at', '<', $end)
                ->with('lines.product')
                ->get();
            foreach ($invoices as $invoice) {
                $addLines($invoice->lines, 1);
            }
            foreach ($this->postedReturns($business, $start, $end, $returnSource, $returnClass) as $row) {
                $addLines($row['document']->loadMissing('lines.product')->lines, -1);
            }
            foreach ($this->cancellationsInPeriod($business, $start, $end, $invoiceClass) as $invoice) {
                $addLines($invoice->lines, -1);
                foreach ($this->returnsForCancellation($invoice) as $return) {
                    $addLines($return->lines, 1);
                }
            }
        }

        $expenses = Expense::query()
            ->where('business_id', $business->getKey())
            ->where('status', '!=', Expense::STATUS_CANCELLED)
            ->where('tax_amount', '>', '0')
            ->where('incurred_at', '>=', $start)
            ->where('incurred_at', '<', $end)
            ->orderBy('id')
            ->get();

        foreach ($expenses as $expense) {
            $net = BigDecimal::of((string) $expense->total_amount)->minus(BigDecimal::of((string) $expense->tax_amount));
            $tax = BigDecimal::of((string) $expense->tax_amount);
            $add('input', $net, $tax, 'unclassified');
            $unclassifiedLines++;
        }

        $cancelledExpenses = Expense::query()
            ->where('business_id', $business->getKey())
            ->where('status', Expense::STATUS_CANCELLED)
            ->where('tax_amount', '>', '0')
            ->where('cancelled_at', '>=', $start)
            ->where('cancelled_at', '<', $end)
            ->orderBy('id')
            ->get();

        foreach ($cancelledExpenses as $expense) {
            $net = BigDecimal::of((string) $expense->total_amount)->minus(BigDecimal::of((string) $expense->tax_amount))->negated();
            $tax = BigDecimal::of((string) $expense->tax_amount)->negated();
            $add('input', $net, $tax, 'unclassified');
            $unclassifiedLines++;
        }

        $scale = fn (array $pair): array => [
            'net' => (string) $pair['net']->toScale(4),
            'tax' => (string) $pair['tax']->toScale(4),
        ];

        return [
            'output' => array_map($scale, $output),
            'input' => array_map($scale, $input),
            'estimated' => $estimated,
            'estimated_lines' => $estimatedLines,
            'unclassified_lines' => $unclassifiedLines,
        ];
    }

    /** @return array{output: string, input: string} */
    private function glTotals(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $outputAccount = AccountMappingResolver::accountFor($business, 'vat_output');
        $inputAccount = AccountMappingResolver::accountFor($business, 'vat_input');

        return [
            'output' => (string) $this->glBalance($business, $outputAccount?->getKey(), $start, $end, 'credit')->toScale(4),
            'input' => (string) $this->glBalance($business, $inputAccount?->getKey(), $start, $end, 'debit')->toScale(4),
        ];
    }

    private function glBalance(Business $business, ?int $accountId, CarbonImmutable $start, CarbonImmutable $end, string $side): BigDecimal
    {
        if ($accountId === null) {
            return BigDecimal::zero();
        }

        $rows = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->whereIn('journal_entries.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->where('journal_entries.created_at', '>=', $start)
            ->where('journal_entries.created_at', '<', $end)
            ->where('journal_entry_lines.gl_account_id', $accountId)
            ->selectRaw('SUM(base_debit) as debit, SUM(base_credit) as credit')
            ->first();

        $debit = BigDecimal::of((string) ($rows->debit ?? '0'));
        $credit = BigDecimal::of((string) ($rows->credit ?? '0'));

        return $side === 'credit' ? $credit->minus($debit) : $debit->minus($credit);
    }

    private function carriedForwardIn(Business $business, CarbonImmutable $start): string
    {
        $previous = VatReturn::query()
            ->where('business_id', $business->getKey())
            ->where('status', VatReturn::STATUS_FILED)
            ->whereDate('period_end', '<=', $start->format('Y-m-d'))
            ->orderBy('period_end', 'desc')
            ->first();

        return $previous === null ? '0.0000' : (string) BigDecimal::of((string) $previous->carried_forward_out)->toScale(4);
    }

    private function dueDate(CarbonImmutable $end): string
    {
        // The return for a month is due by the last day of the
        // following month (ETA rule, verified 4 Dec 2026).
        return $end->endOfMonth()->format('Y-m-d');
    }

    /**
     * @param  array{documents: array<string, list<array<string, mixed>>>}  $output
     * @param  array{documents: array<string, list<array<string, mixed>>>}  $input
     * @return list<array<string, mixed>>
     */
    private function unmatchedGlLines(Business $business, CarbonImmutable $start, CarbonImmutable $end, array $output, array $input): array
    {
        $outputAccount = AccountMappingResolver::accountFor($business, 'vat_output');
        $inputAccount = AccountMappingResolver::accountFor($business, 'vat_input');
        $accountIds = array_values(array_filter([$outputAccount?->getKey(), $inputAccount?->getKey()]));

        if ($accountIds === []) {
            return [];
        }

        $matched = new Collection;

        foreach ($output['documents']['sales_invoices'] as $row) {
            $matched->push('sales_invoice|'.$row['id']);
        }

        foreach ($output['documents']['sales_cancellations'] as $row) {
            // The reversal journal has its own source type.
            $matched->push('sales_invoice_reversal|'.$row['id']);
        }

        foreach ($output['documents']['sales_returns'] as $row) {
            $matched->push('sales_return|'.$row['id']);
        }

        foreach ($input['documents']['purchase_invoices'] as $row) {
            $matched->push('purchase_invoice|'.$row['id']);
        }

        foreach ($input['documents']['purchase_cancellations'] as $row) {
            $matched->push('purchase_invoice_reversal|'.$row['id']);
        }

        foreach ($input['documents']['purchase_returns'] as $row) {
            $matched->push('purchase_return|'.$row['id']);
        }

        foreach ($input['documents']['expenses'] as $row) {
            $matched->push('expense|'.$row['id']);
        }

        foreach ($input['documents']['expense_cancellations'] as $row) {
            // The cancel journal has its own source type.
            $matched->push('expense_cancel|'.$row['id']);
        }

        $lines = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->whereIn('journal_entries.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->where('journal_entries.created_at', '>=', $start)
            ->where('journal_entries.created_at', '<', $end)
            ->whereIn('journal_entry_lines.gl_account_id', $accountIds)
            ->select('journal_entry_lines.*', 'journal_entries.source_type', 'journal_entries.source_id', 'journal_entries.document_number', 'journal_entries.created_at as entry_created_at')
            ->orderBy('journal_entries.created_at')
            ->toBase()
            ->get();

        $unmatched = [];

        foreach ($lines as $line) {
            $key = $line->source_type.'|'.$line->source_id;

            if ($matched->contains($key)) {
                continue;
            }

            $unmatched[] = [
                'entry_id' => (int) $line->journal_entry_id,
                'document_number' => (string) $line->document_number,
                'date' => CarbonImmutable::parse((string) $line->entry_created_at)->format('Y-m-d'),
                'source_type' => (string) $line->source_type,
                'account' => (int) $line->gl_account_id === (int) $outputAccount?->getKey() ? 'vat_output' : 'vat_input',
                'debit' => (string) BigDecimal::of((string) $line->base_debit)->toScale(4),
                'credit' => (string) BigDecimal::of((string) $line->base_credit)->toScale(4),
            ];
        }

        return $unmatched;
    }

    /** @return array<string, mixed> */
    private function documentRow(int $id, string $number, CarbonImmutable $date, BigDecimal $net, BigDecimal $tax): array
    {
        return [
            'id' => $id,
            'document_number' => $number,
            'date' => $date->format('Y-m-d'),
            'net' => (string) $net->toScale(4),
            'tax' => (string) $tax->toScale(4),
        ];
    }
}
