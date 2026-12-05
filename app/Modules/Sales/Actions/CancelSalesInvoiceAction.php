<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Tax\Actions\ReverseStampDutyAction;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a POSTED sales invoice (F8.10, E8.16).
 * The invoice is never edited or deleted: a
 * separate reversal journal undoes it and the
 * invoice keeps its history (status
 * `cancelled`, reason, actor, journal link).
 *
 * The reversal is NET of posted returns — a
 * return already reversed part of the sale,
 * so the cancel reverses only the remainder
 * (per line: sold base minus posted-returned
 * base, at the line's cost snapshot; header:
 * invoice totals minus posted returns'
 * totals). With no returns the net is the
 * full invoice.
 *
 * Allocations are reversed, not refunded:
 * every active allocation on the invoice
 * flips to `reversed` and the payments
 * become unapplied credit the user can
 * re-allocate or refund through F5.6. The
 * reversal journal credits receivables for
 * the full NET total — the receivable is
 * extinguished and the cash stays with the
 * business as unapplied receipts.
 *
 * The reversal is NEVER backdated: it posts
 * at now(), in the current open period. If
 * the invoice's own period is closed the
 * cancel still succeeds (the reversal lands
 * in the current period); if the CURRENT
 * period is closed, PostingService refuses
 * with `accounting.journal_closed_period`
 * — that is the "locked after period close".
 *
 * Refusals: a draft (nothing to cancel), an
 * already-cancelled invoice (the status guard
 * is the idempotency), cable lines (the cut
 * cannot be undone — correct with a return),
 * and order-linked invoices (unwinding an
 * F8.8 fulfillment is out of scope — correct
 * with a return).
 *
 * @param  array{reason?: string}  $data
 */
final class CancelSalesInvoiceAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesInvoice $invoice */
        /** @var array{reason?: string} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.invoice_foreign'),
            ]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => trans('sales.cancel_reason_required'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $invoice, $reason, $actor, $businessId): SalesInvoice {
            return DB::transaction(function () use ($business, $invoice, $reason, $actor, $businessId): SalesInvoice {
                // ADR-006 sales order: the customer
                // row first, then the stock balances
                // ascending, then the journal insert.
                // The status is re-checked AFTER the
                // customer lock, so two concurrent
                // cancels serialize and the second
                // sees the cancelled status.
                $invoice->customer()->lockForUpdate()->first();

                $invoice = $invoice->fresh() ?? $invoice;

                if (! $invoice->isPosted()) {
                    throw ValidationException::withMessages([
                        'invoice' => $invoice->isCancelled()
                            ? trans('sales.invoice_already_cancelled')
                            : trans('sales.invoice_not_posted'),
                    ]);
                }

                if ($invoice->sales_order_id !== null) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('sales.cancel_order_invoice_refused'),
                    ]);
                }

                $lines = $invoice->lines()->orderBy('id')->get();

                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.lines_empty'),
                    ]);
                }

                if ($lines->contains(fn ($line): bool => $line->cable_roll_id !== null)) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('sales.cancel_cable_refused'),
                    ]);
                }

                // F15.3 D5: cancelling a consignment sale
                // would leave the payable on the
                // consignment purchase invoice standing
                // while the sale is undone — correct it
                // with a sales return instead, which
                // reverses the payable.
                if ($invoice->consignment_purchase_invoice_id !== null) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('consignment.cancel_refused'),
                    ]);
                }

                $keys = [];

                foreach ($lines as $line) {
                    $keys[] = [
                        (int) $invoice->warehouse_id,
                        (int) $line->product_id,
                        $line->variant_id !== null ? (int) $line->variant_id : null,
                    ];
                }

                StockBalanceLocker::lockKeys($business, $keys);

                // The posted returns on this
                // invoice: their header totals are
                // what the net amounts subtract,
                // their lines are what the per-line
                // remaining quantities subtract.
                $postedReturnIds = SalesReturn::query()
                    ->where('business_id', $businessId)
                    ->where('sales_invoice_id', $invoice->getKey())
                    ->where('status', SalesReturn::STATUS_POSTED)
                    ->pluck('id');

                $returnedSubtotal = '0.0000';
                $returnedTax = '0.0000';
                $returnedTotal = '0.0000';

                if ($postedReturnIds->isNotEmpty()) {
                    $returnedSubtotal = (string) SalesReturn::query()
                        ->whereIn('id', $postedReturnIds)
                        ->sum('subtotal_amount');
                    $returnedTax = (string) SalesReturn::query()
                        ->whereIn('id', $postedReturnIds)
                        ->sum('tax_amount');
                    $returnedTotal = (string) SalesReturn::query()
                        ->whereIn('id', $postedReturnIds)
                        ->sum('total_amount');
                }

                $netSubtotal = BigDecimal::of($invoice->subtotal_amount)
                    ->minus(BigDecimal::of($returnedSubtotal))
                    ->toScale(4, RoundingMode::HalfUp);
                $netTax = BigDecimal::of($invoice->tax_amount)
                    ->minus(BigDecimal::of($returnedTax))
                    ->toScale(4, RoundingMode::HalfUp);
                $netTotal = BigDecimal::of($invoice->total_amount)
                    ->minus(BigDecimal::of($returnedTotal))
                    ->toScale(4, RoundingMode::HalfUp);

                $netCost = BigDecimal::zero();
                $movementWriter = app(RecordStockMovementAction::class);

                foreach ($lines as $line) {
                    $returnedBase = BigDecimal::zero();

                    if ($postedReturnIds->isNotEmpty()) {
                        $returnedBase = BigDecimal::of((string) SalesReturnLine::query()
                            ->whereIn('sales_return_id', $postedReturnIds)
                            ->where('sales_invoice_line_id', $line->getKey())
                            ->sum('base_quantity'));
                    }

                    $remainingBase = BigDecimal::of($line->base_quantity)->minus($returnedBase);

                    if (! $remainingBase->isPositive()) {
                        continue;
                    }

                    $lineCost = $remainingBase->multipliedBy(BigDecimal::of($line->cost_snapshot));
                    $netCost = $netCost->plus($lineCost);

                    $factor = BigDecimal::of($line->conversion_factor_snapshot);

                    $movementWriter($business, [
                        'warehouse_id' => (int) $invoice->warehouse_id,
                        'product_id' => (int) $line->product_id,
                        'variant_id' => $line->variant_id,
                        'movement_type' => StockMovement::TYPE_SALE_REVERSAL,
                        'source_type' => 'sales_invoice',
                        'source_id' => (int) $invoice->getKey(),
                        'source_number' => $invoice->document_number,
                        'unit_id' => $line->unit_id,
                        'unit_quantity' => (string) $remainingBase
                            ->dividedBy($factor->isZero() ? BigDecimal::one() : $factor, 3, RoundingMode::HalfUp)
                            ->toScale(3, RoundingMode::HalfUp),
                        'conversion_factor' => (string) $line->conversion_factor_snapshot,
                        'unit_cost' => (string) $line->cost_snapshot,
                    ], $actor);
                }

                $netCost = $netCost->toScale(4, RoundingMode::HalfUp);

                // The allocations reverse — the
                // money stays as unapplied credit
                // on the payments (F5.6), never
                // silently refunded here. The
                // allocated amount is read BEFORE
                // the reversal: it decides how
                // the journal's credit side splits
                // (decision 5).
                $allocated = BigDecimal::of($invoice->allocatedAmount());

                PaymentAllocation::query()
                    ->where('allocatable_type', 'sales_invoice')
                    ->where('allocatable_id', (string) $invoice->getKey())
                    ->where('status', PaymentAllocation::STATUS_ACTIVE)
                    ->update(['status' => PaymentAllocation::STATUS_REVERSED]);

                $journal = null;

                if ($netTotal->isPositive()) {
                    $inventoryAccount = AccountMappingResolver::accountFor($business, 'inventory');
                    $salesAccount = AccountMappingResolver::accountFor($business, 'sales');
                    $vatAccount = AccountMappingResolver::accountFor($business, 'vat_output');
                    $cogsAccount = AccountMappingResolver::accountFor($business, 'cogs');
                    $receivablesAccount = AccountMappingResolver::accountFor($business, 'receivables');
                    $advancesAccount = AccountMappingResolver::accountFor($business, 'customer_advances');

                    foreach ([
                        'inventory' => $inventoryAccount,
                        'sales' => $salesAccount,
                        'vat_output' => $vatAccount,
                        'cogs' => $cogsAccount,
                        'receivables' => $receivablesAccount,
                        'customer_advances' => $advancesAccount,
                    ] as $role => $account) {
                        if ($account === null) {
                            throw ValidationException::withMessages([
                                'invoice' => trans('sales.post_unmapped_role', ['role' => $role]),
                            ]);
                        }
                    }

                    // The credit side splits the way
                    // the F5.6 receipt journal splits
                    // its own: the unpaid remainder
                    // credits receivables, the paid
                    // part credits customer advances
                    // (decision 5). The allocated
                    // part can never exceed the net
                    // total — the F5.6 allocation
                    // guard caps it at the net-of-
                    // returns total.
                    $receivablesCredit = $netTotal->minus($allocated)->toScale(4, RoundingMode::HalfUp);

                    $journalLines = [
                        [
                            'gl_account_id' => (int) $salesAccount->getKey(),
                            'debit' => (string) $netSubtotal->toScale(4, RoundingMode::HalfUp),
                            'credit' => '0.0000',
                        ],
                    ];

                    if ($receivablesCredit->isPositive()) {
                        $journalLines[] = [
                            'gl_account_id' => (int) $receivablesAccount->getKey(),
                            'debit' => '0.0000',
                            'credit' => (string) $receivablesCredit->toScale(4, RoundingMode::HalfUp),
                        ];
                    }

                    if ($allocated->isPositive()) {
                        $journalLines[] = [
                            'gl_account_id' => (int) $advancesAccount->getKey(),
                            'debit' => '0.0000',
                            'credit' => (string) $allocated->toScale(4, RoundingMode::HalfUp),
                        ];
                    }

                    if ($netTax->isPositive()) {
                        $journalLines[] = [
                            'gl_account_id' => (int) $vatAccount->getKey(),
                            'debit' => (string) $netTax->toScale(4, RoundingMode::HalfUp),
                            'credit' => '0.0000',
                        ];
                    }

                    if ($netCost->isPositive()) {
                        $journalLines[] = [
                            'gl_account_id' => (int) $inventoryAccount->getKey(),
                            'debit' => (string) $netCost->toScale(4, RoundingMode::HalfUp),
                            'credit' => '0.0000',
                        ];
                        $journalLines[] = [
                            'gl_account_id' => (int) $cogsAccount->getKey(),
                            'debit' => '0.0000',
                            'credit' => (string) $netCost->toScale(4, RoundingMode::HalfUp),
                        ];
                    }

                    /** @var JournalEntry $journal */
                    $journal = app(PostingService::class)->post(
                        $business,
                        'sales_invoice_reversal',
                        (int) $invoice->getKey(),
                        $invoice->document_number,
                        $invoice->currency,
                        (string) $invoice->exchange_rate,
                        CarbonImmutable::now(),
                        $journalLines,
                        $invoice->branch_id,
                        $actor,
                    );
                }

                // F13.3: the stamp duty assessed on this invoice
                // reverses with it (a pending assessment only — a
                // remitted one keeps its money already paid).
                $assessment = StampDutyAssessment::query()
                    ->where('business_id', $businessId)
                    ->where('document_type', 'sales_invoice')
                    ->where('document_id', $invoice->getKey())
                    ->where('status', StampDutyAssessment::STATUS_PENDING)
                    ->first();

                if ($assessment !== null) {
                    app(ReverseStampDutyAction::class)(
                        $business,
                        $assessment,
                        $actor,
                        $invoice->branch_id,
                    );
                }

                $invoice->update([
                    'status' => SalesInvoice::STATUS_CANCELLED,
                    'cancelled_at' => CarbonImmutable::now(),
                    'cancel_reason' => $reason,
                    'cancelled_by' => $actor->getKey(),
                    'reversal_journal_entry_id' => $journal !== null ? $journal->getKey() : null,
                ]);

                AuditLogger::record('sales.invoice_cancelled', $invoice, [
                    'document_number' => $invoice->document_number,
                    'cancel_reason' => $reason,
                    'journal_entry_id' => $journal !== null ? $journal->getKey() : null,
                    'net_total' => (string) $netTotal->toScale(4, RoundingMode::HalfUp),
                    'net_tax' => (string) $netTax->toScale(4, RoundingMode::HalfUp),
                    'net_cost' => (string) $netCost->toScale(4, RoundingMode::HalfUp),
                    'allocated_amount' => (string) $allocated->toScale(4, RoundingMode::HalfUp),
                ], $actor, $businessId);

                return $invoice->fresh();
            });
        });
    }
}
