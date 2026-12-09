<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\CollectionPromise;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The collections aging surface (F9.6, E9.9/E9.10): the overdue
 * worklist, the aging buckets, and the reports. Everything here
 * is derived from POSTED sales invoices and their allocations —
 * nothing in this service posts a journal or moves cash.
 *
 * A due date is the invoice's stored `due_date` when present,
 * otherwise its posted calendar date plus the customer's
 * `payment_terms_days`; age is today minus the due
 * date, compared as Y-m-d strings (the F9.3 lesson: the business
 * timezone is Africa/Cairo, never a Carbon instant).
 */
final class CollectionAgingService
{
    public const BUCKET_1_30 = '1_30';

    public const BUCKET_31_60 = '31_60';

    public const BUCKET_61_90 = '61_90';

    public const BUCKET_90_PLUS = '90_plus';

    public const BUCKETS = [
        self::BUCKET_1_30,
        self::BUCKET_31_60,
        self::BUCKET_61_90,
        self::BUCKET_90_PLUS,
    ];

    public static function bucketFor(int $ageDays): string
    {
        return match (true) {
            $ageDays <= 30 => self::BUCKET_1_30,
            $ageDays <= 60 => self::BUCKET_31_60,
            $ageDays <= 90 => self::BUCKET_61_90,
            default => self::BUCKET_90_PLUS,
        };
    }

    /**
     * The due calendar date of one POSTED invoice (posted date +
     * the customer's payment terms). Null when the invoice has
     * no posted date — a draft has no due date.
     */
    public static function dueDateFor(SalesInvoice $invoice, Customer $customer): ?string
    {
        // Batch E: an explicit stored due date wins over the
        // derived posted-date + payment-terms date.
        if ($invoice->due_date !== null) {
            return $invoice->due_date->toDateString();
        }

        if ($invoice->posted_at === null) {
            return null;
        }

        return CarbonImmutable::parse($invoice->posted_at->toDateString())
            ->addDays((int) $customer->payment_terms_days)
            ->toDateString();
    }

    /**
     * The overdue worklist: one row per customer with POSTED
     * invoices whose due date is before today and whose
     * outstanding is above zero, sorted by outstanding desc,
     * then by oldest age desc. The branch / salesperson /
     * group / minimum-age filters narrow — they never widen.
     * The minimum age filters at the customer-row level (a row
     * stays when its oldest overdue invoice is at least that
     * old), so a kept row still shows the customer's full
     * overdue outstanding.
     *
     * @return list<array{customer_id: int, customer_name: string, group_id: int|null, outstanding: string, oldest_due_date: string, max_age_days: int, invoice_count: int, bucket: string, invoices: list<array{id: int, document_number: string, due_date: string, age_days: int, total: string, outstanding: string, branch_id: int|null, salesperson_id: int|null}>}>
     */
    public function overdueRows(Business $business, CarbonImmutable $today, ?int $branchId = null, ?int $salespersonId = null, ?int $groupId = null, ?int $minAgeDays = null): array
    {
        $todayString = $today->toDateString();

        $query = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->whereNotNull('posted_at')
            ->with('customer')
            ->orderBy('posted_at');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($salespersonId !== null) {
            $query->where('salesperson_id', $salespersonId);
        }

        /** @var list<SalesInvoice> $invoices */
        $invoices = $query->get()->all();

        /** @var array<int, array{customer_id: int, customer_name: string, group_id: int|null, outstanding: string, oldest_due_date: string, max_age_days: int, invoice_count: int, bucket: string, invoices: list<array{id: int, document_number: string, due_date: string, age_days: int, total: string, outstanding: string, branch_id: int|null, salesperson_id: int|null}>}> $rows */
        $rows = [];

        foreach ($invoices as $invoice) {
            $customer = $invoice->customer;

            if ($customer === null) {
                continue;
            }

            if ($groupId !== null && (int) $customer->group_id !== $groupId) {
                continue;
            }

            $dueDate = self::dueDateFor($invoice, $customer);

            if ($dueDate === null || $dueDate >= $todayString) {
                continue;
            }

            $outstanding = BigDecimal::of($invoice->outstandingAmount());

            if ($outstanding->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            $ageDays = (int) CarbonImmutable::parse($dueDate)->diffInDays($today);
            $customerId = (int) $customer->getKey();

            if (! isset($rows[$customerId])) {
                $rows[$customerId] = [
                    'customer_id' => $customerId,
                    'customer_name' => (string) $customer->name,
                    'group_id' => $customer->group_id !== null ? (int) $customer->group_id : null,
                    'outstanding' => '0.0000',
                    'oldest_due_date' => $dueDate,
                    'max_age_days' => $ageDays,
                    'invoice_count' => 0,
                    'bucket' => self::bucketFor($ageDays),
                    'invoices' => [],
                ];
            }

            $rows[$customerId]['outstanding'] = BigDecimal::of($rows[$customerId]['outstanding'])
                ->plus($outstanding)
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();
            $rows[$customerId]['invoice_count']++;
            $rows[$customerId]['invoices'][] = [
                'id' => (int) $invoice->getKey(),
                'document_number' => (string) $invoice->document_number,
                'due_date' => $dueDate,
                'age_days' => $ageDays,
                'total' => BigDecimal::of((string) $invoice->total_amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                'outstanding' => $outstanding->toScale(4, RoundingMode::HalfUp)->__toString(),
                'branch_id' => $invoice->branch_id !== null ? (int) $invoice->branch_id : null,
                'salesperson_id' => $invoice->salesperson_id !== null ? (int) $invoice->salesperson_id : null,
            ];

            if ($dueDate < $rows[$customerId]['oldest_due_date']) {
                $rows[$customerId]['oldest_due_date'] = $dueDate;
            }

            if ($ageDays > $rows[$customerId]['max_age_days']) {
                $rows[$customerId]['max_age_days'] = $ageDays;
                $rows[$customerId]['bucket'] = self::bucketFor($ageDays);
            }
        }

        $list = array_values($rows);

        if ($minAgeDays !== null) {
            $list = array_values(array_filter(
                $list,
                static fn (array $row): bool => $row['max_age_days'] >= $minAgeDays,
            ));
        }

        usort($list, function (array $a, array $b): int {
            $compared = BigDecimal::of($b['outstanding'])->compareTo(BigDecimal::of($a['outstanding']));

            return $compared !== 0 ? $compared : $b['max_age_days'] <=> $a['max_age_days'];
        });

        return $list;
    }

    /**
     * The age (in days) of the customer's OLDEST overdue POSTED
     * invoice, or null when nothing is overdue. This is the
     * input to the F9.6 days-block rule in CreditControlService.
     */
    public function oldestOverdueAgeDays(Business $business, Customer $customer, CarbonImmutable $today): ?int
    {
        $rows = $this->overdueRows($business, $today);

        foreach ($rows as $row) {
            if ($row['customer_id'] === (int) $customer->getKey()) {
                return $row['max_age_days'];
            }
        }

        return null;
    }

    /**
     * The customer's total outstanding across POSTED invoices
     * (the promise snapshot and the worklist both use it).
     */
    public function customerOutstanding(Business $business, Customer $customer): string
    {
        /** @var list<SalesInvoice> $invoices */
        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('customer_id', $customer->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->get()
            ->all();

        $total = BigDecimal::zero();

        foreach ($invoices as $invoice) {
            $total = $total->plus(BigDecimal::of($invoice->outstandingAmount()));
        }

        return $total->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * Overdue by age: bucket totals + customer counts.
     *
     * @return array<string, array{total: string, customers: int, invoices: int}>
     */
    public function overdueByAgeReport(Business $business, CarbonImmutable $today): array
    {
        $report = [];

        foreach (self::BUCKETS as $bucket) {
            $report[$bucket] = ['total' => '0.0000', 'customers' => 0, 'invoices' => 0];
        }

        foreach ($this->overdueRows($business, $today) as $row) {
            $bucket = $row['bucket'];
            $report[$bucket]['total'] = BigDecimal::of($report[$bucket]['total'])
                ->plus(BigDecimal::of($row['outstanding']))
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();
            $report[$bucket]['customers']++;
            $report[$bucket]['invoices'] += $row['invoice_count'];
        }

        return $report;
    }

    /**
     * Collection effectiveness: promises kept/broken (counts and
     * amounts) and the amounts actually collected in the period
     * (active payment + cheque allocations on sales invoices,
     * created in the period). All dates are Y-m-d strings.
     *
     * @return array{promises_kept: int, promises_kept_amount: string, promises_broken: int, promises_broken_amount: string, collected: string}
     */
    public function effectivenessReport(Business $business, ?string $from = null, ?string $to = null): array
    {
        $promises = CollectionPromise::query()
            ->where('business_id', $business->getKey())
            ->whereIn('status', [CollectionPromise::STATUS_KEPT, CollectionPromise::STATUS_BROKEN]);

        if ($from !== null) {
            $promises->whereDate('resolved_at', '>=', $from);
        }

        if ($to !== null) {
            $promises->whereDate('resolved_at', '<=', $to);
        }

        $kept = 0;
        $keptAmount = BigDecimal::zero();
        $broken = 0;
        $brokenAmount = BigDecimal::zero();

        foreach ($promises->get(['status', 'amount']) as $promise) {
            if ($promise->status === CollectionPromise::STATUS_KEPT) {
                $kept++;
                $keptAmount = $keptAmount->plus(BigDecimal::of((string) $promise->amount));
            } else {
                $broken++;
                $brokenAmount = $brokenAmount->plus(BigDecimal::of((string) $promise->amount));
            }
        }

        $collected = BigDecimal::zero();

        $paymentSum = DB::table('payment_allocations')
            ->where('allocatable_type', 'sales_invoice')
            ->where('status', 'active')
            ->whereIn('allocatable_id', function ($query) use ($business) {
                $query->select('id')->from('sales_invoices')->where('business_id', $business->getKey());
            });

        $chequeSum = DB::table('cheque_allocations')
            ->join('cheques', 'cheque_allocations.cheque_id', '=', 'cheques.id')
            ->where('cheque_allocations.allocatable_type', 'sales_invoice')
            ->where('cheque_allocations.status', 'active')
            ->where('cheques.business_id', $business->getKey());

        if ($from !== null) {
            $paymentSum->whereDate('payment_allocations.created_at', '>=', $from);
            $chequeSum->whereDate('cheque_allocations.created_at', '>=', $from);
        }

        if ($to !== null) {
            $paymentSum->whereDate('payment_allocations.created_at', '<=', $to);
            $chequeSum->whereDate('cheque_allocations.created_at', '<=', $to);
        }

        $collected = $collected
            ->plus(BigDecimal::of((string) $paymentSum->sum('allocated_amount')))
            ->plus(BigDecimal::of((string) $chequeSum->sum('cheque_allocations.allocated_amount')));

        return [
            'promises_kept' => $kept,
            'promises_kept_amount' => $keptAmount->toScale(4, RoundingMode::HalfUp)->__toString(),
            'promises_broken' => $broken,
            'promises_broken_amount' => $brokenAmount->toScale(4, RoundingMode::HalfUp)->__toString(),
            'collected' => $collected->toScale(4, RoundingMode::HalfUp)->__toString(),
        ];
    }
}
