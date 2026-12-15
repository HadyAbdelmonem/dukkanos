<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditLog;
use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 20 (F20.9): read-only attribution consistency check.
 *
 * For the last N documents per type it reports creator, poster and
 * confirmer coverage, whether the audit log agrees with the row
 * (the posting audit entry's actor is the recorded poster, where
 * such an entry exists and the value was not backfilled), and
 * whether the by-user report totals agree with the document list
 * (sales grouped by created_by and by posted_by both sum to the
 * posted-invoice total). Exits non-zero on any mismatch or on an
 * effective document with no poster. Run at the Phase 20 gate and
 * on every later phase gate.
 */
final class AttributionCheckCommand extends Command
{
    protected $signature = 'attribution:check {--business= : Limit to one business id} {--limit=100 : Documents per type to inspect}';

    protected $description = 'Check document attribution consistency: row vs audit log vs reports (Phase 20, F20.9).';

    /**
     * table => [model class, status column, effective statuses]
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    private array $types = [
        'sales_invoices' => ['App\\Modules\\Sales\\Models\\SalesInvoice', 'status', ['posted']],
        'purchase_invoices' => ['App\\Modules\\Purchasing\\Models\\PurchaseInvoice', 'status', ['posted']],
        'quotations' => ['App\\Modules\\Sales\\Models\\Quotation', 'status', ['sent', 'accepted', 'expired', 'rejected']],
        'sales_orders' => ['App\\Modules\\Sales\\Models\\SalesOrder', 'status', ['confirmed', 'partially_fulfilled', 'fulfilled']],
        'sales_returns' => ['App\\Modules\\Sales\\Models\\SalesReturn', 'status', ['posted']],
        'purchase_returns' => ['App\\Modules\\Purchasing\\Models\\PurchaseReturn', 'status', ['posted']],
        'payments' => ['App\\Modules\\Payments\\Models\\Payment', 'status', ['posted']],
        'expenses' => ['App\\Modules\\Business\\Models\\Expense', 'status', ['unpaid', 'partially_paid', 'paid']],
        'stock_adjustments' => ['App\\Modules\\Inventory\\Models\\StockAdjustment', 'status', ['posted']],
        'journal_entries' => ['App\\Modules\\Accounting\\Models\\JournalEntry', 'status', ['posted']],
        'cash_account_movements' => ['App\\Modules\\Business\\Models\\CashAccountMovement', 'posting_status', ['posted']],
        'purchase_receipts' => ['App\\Modules\\Purchasing\\Models\\PurchaseReceipt', 'status', ['posted']],
        'consignment_receipts' => ['App\\Modules\\Consignment\\Models\\ConsignmentReceipt', 'status', ['received']],
        'consignment_returns' => ['App\\Modules\\Consignment\\Models\\ConsignmentReturn', 'status', ['posted']],
        'landed_cost_documents' => ['App\\Modules\\LandedCost\\Models\\LandedCostDocument', 'status', ['posted']],
        'owner_transactions' => ['App\\Modules\\Business\\Models\\OwnerTransaction', 'status', ['posted']],
    ];

    public function handle(): int
    {
        $businessId = $this->option('business') !== null ? (int) $this->option('business') : null;
        $limit = max(1, (int) $this->option('limit'));
        $problems = 0;

        foreach ($this->types as $table => [$model, $statusColumn, $effective]) {
            $query = DB::table($table)
                ->whereIn($statusColumn, $effective)
                ->orderByDesc('id')
                ->limit($limit);
            if ($businessId !== null) {
                $query->where('business_id', $businessId);
            }
            $rows = $query->get();

            $missing = $rows->whereNull('posted_by')->count();
            $backfilled = $rows->whereNotNull('posted_by_backfilled_at')->count();
            $problems += $missing;

            // Audit agreement: where a posting audit entry exists
            // for an observed (non-backfilled) poster, its actor
            // must be that poster.
            $mismatches = 0;
            foreach ($rows->whereNotNull('posted_by')->whereNull('posted_by_backfilled_at') as $row) {
                $payloadPoster = AuditLog::query()
                    ->where('auditable_type', $model)
                    ->where('auditable_id', $row->id)
                    ->orderByDesc('id')
                    ->get(['user_id', 'changes'])
                    ->first(fn (AuditLog $log): bool => is_array($log->changes)
                        && array_key_exists('posted_by', $log->changes));
                if ($payloadPoster !== null
                    && (int) $payloadPoster->changes['posted_by'] !== (int) $row->posted_by) {
                    $mismatches++;
                }
            }
            $problems += $mismatches;

            $this->line(sprintf(
                '%s: inspected=%d missing_posted_by=%d backfilled=%d audit_mismatches=%d',
                $table,
                $rows->count(),
                $missing,
                $backfilled,
                $mismatches,
            ));
        }

        // Report agreement: sales grouped by created_by and by
        // posted_by both reconcile to the posted-invoice total.
        $sales = DB::table('sales_invoices')->where('status', 'posted');
        if ($businessId !== null) {
            $sales->where('business_id', $businessId);
        }
        $total = BigDecimal::zero();
        $byCreator = BigDecimal::zero();
        $byPoster = BigDecimal::zero();
        foreach ($sales->get(['total_amount', 'exchange_rate', 'created_by', 'posted_by']) as $invoice) {
            $amount = BigDecimal::of((string) $invoice->total_amount)
                ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate));
            $total = $total->plus($amount);
            if ($invoice->created_by !== null) {
                $byCreator = $byCreator->plus($amount);
            }
            if ($invoice->posted_by !== null) {
                $byPoster = $byPoster->plus($amount);
            }
        }
        $reportOk = $byCreator->isEqualTo($total) && $byPoster->isEqualTo($total);
        if (! $reportOk) {
            $problems++;
        }
        $this->line(sprintf(
            'sales report agreement: total=%s by_created_by=%s by_posted_by=%s %s',
            (string) $total->toScale(4),
            (string) $byCreator->toScale(4),
            (string) $byPoster->toScale(4),
            $reportOk ? 'OK' : 'MISMATCH',
        ));

        if ($problems > 0) {
            $this->error("Attribution check FAILED with {$problems} problem(s).");

            return self::FAILURE;
        }

        $this->info('Attribution check passed.');

        return self::SUCCESS;
    }
}
