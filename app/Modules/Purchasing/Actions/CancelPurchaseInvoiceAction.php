<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\LandedCost\Models\LandedCostAllocation;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\PurchaseReturnLine;
use App\Modules\Purchasing\Models\SupplierCredit;
use App\Modules\Purchasing\Services\PurchaseOrderStatusService;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a POSTED purchase invoice (Dec 2026).
 *
 * The invoice is never edited or deleted: a separate reversing journal
 * undoes it and the invoice keeps its history (status
 * `cancelled_by_reversal`, reason, actor, journal link).
 *
 * The reversal is NET of posted purchase returns — a return already
 * reversed part of the invoice, so the cancel reverses only the
 * remainder. The remainder is read from the books, not recomputed: the
 * invoice's own journal effect (debit − credit per account) plus the
 * effect of every posted return's journal gives what is still standing,
 * and the cancel posts the mirror of that. With no returns the net is
 * the full invoice.
 *
 * Stock: the invoice's receipt movements are reversed net of the
 * quantities the posted returns already took back, at the cost the
 * receipt carried, through the one stock-ledger writer. A movement that
 * was already reversed by hand is skipped.
 *
 * Allocations are reversed, not refunded: every active payment and
 * cheque allocation on the invoice flips to `reversed`, so the payable
 * is extinguished and the money stays with the business as unapplied
 * credit the user can re-allocate.
 *
 * The reversal is NEVER backdated: it posts at now(), in the current
 * open period (PostingService refuses a closed period).
 *
 * Refusals: a draft (nothing to cancel), an already-cancelled invoice
 * (the status guard is the idempotency), a consignment invoice (its
 * payable belongs to the consignor), and an invoice whose receipt
 * carries a posted landed-cost document (cancel that first, otherwise
 * its capitalised cost would be left behind).
 *
 * @param  array{reason?: string}  $data
 */
final class CancelPurchaseInvoiceAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseInvoice $invoice */
        /** @var array{reason?: string} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('purchasing.invoice_foreign'),
            ]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => trans('purchasing.cancel_reason_required'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $invoice, $reason, $actor, $businessId): PurchaseInvoice {
            return DB::transaction(function () use ($business, $invoice, $reason, $actor, $businessId): PurchaseInvoice {
                // Lock order: the supplier row, then the stock balances
                // ascending, then the journal insert.
                $invoice->supplier()->lockForUpdate()->first();

                $invoice = $invoice->fresh() ?? $invoice;

                if ($invoice->status === PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.already_cancelled'),
                    ]);
                }

                if (! $invoice->isPosted()) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.not_posted'),
                    ]);
                }

                if ((bool) $invoice->is_consignment) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.cancel_consignment_refused'),
                    ]);
                }

                $lines = $invoice->lines()->orderBy('id')->get();

                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages([
                        'lines' => trans('purchasing.lines_empty'),
                    ]);
                }

                // A posted landed-cost document capitalised extra value
                // onto this receipt; undoing the invoice would leave that
                // value without its goods.
                $receiptId = $invoice->receipt()->value('id');

                if ($receiptId !== null && LandedCostAllocation::query()->where('purchase_receipt_id', (int) $receiptId)->exists()) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.cancel_landed_cost_refused'),
                    ]);
                }

                // ع7: a supplier credit note already reduced this
                // payable outside the invoice journal; cancelling
                // would double-count it. Refuse until it is dealt
                // with (the RMA/credit path owns that reversal).
                if (SupplierCredit::query()->where('business_id', $businessId)->where('purchase_invoice_id', $invoice->getKey())->exists()) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.cancel_credit_note_refused'),
                    ]);
                }

                // ع7: withholding on a payment allocated to this
                // invoice is a tax position tied to settling it;
                // cancelling the invoice must not orphan it.
                $withheld = WithholdingDeduction::query()
                    ->where('business_id', $businessId)
                    ->where('status', '!=', WithholdingDeduction::STATUS_REVERSED)
                    ->whereIn('payment_id', PaymentAllocation::query()
                        ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
                        ->where('payments.business_id', $businessId)
                        ->where('payment_allocations.allocatable_type', 'purchase_invoice')
                        ->where('payment_allocations.allocatable_id', (string) $invoice->getKey())
                        ->select('payment_allocations.payment_id'))
                    ->exists();

                if ($withheld) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.cancel_withholding_refused'),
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

                $invoiceMovements = StockMovement::query()
                    ->where('business_id', $businessId)
                    ->where('source_type', 'purchase_invoice')
                    ->where('source_id', $invoice->getKey())
                    ->orderBy('id')
                    ->get();

                foreach ($invoiceMovements as $movement) {
                    $keys[] = [(int) $movement->warehouse_id, (int) $movement->product_id, $movement->variant_id !== null ? (int) $movement->variant_id : null];
                }

                StockBalanceLocker::lockKeys($business, $keys);

                $postedReturnIds = PurchaseReturn::query()
                    ->where('business_id', $businessId)
                    ->where('purchase_invoice_id', $invoice->getKey())
                    ->where('status', PurchaseReturn::STATUS_POSTED)
                    ->pluck('id');

                $original = JournalEntry::query()
                    ->where('business_id', $businessId)
                    ->where('source_type', 'purchase_invoice')
                    ->where('source_id', $invoice->getKey())
                    ->with('lines')
                    ->first();

                if ($original === null) {
                    throw ValidationException::withMessages([
                        'invoice' => trans('purchasing.cancel_no_journal'),
                    ]);
                }

                // What is still standing on the books: the invoice's own
                // effect plus every posted return's effect, per account.
                $effect = [];

                $addEffect = function (JournalEntry $entry) use (&$effect): void {
                    foreach ($entry->lines as $line) {
                        $account = (int) $line->gl_account_id;
                        $effect[$account] = ($effect[$account] ?? BigDecimal::zero())
                            ->plus(BigDecimal::of((string) $line->debit))
                            ->minus(BigDecimal::of((string) $line->credit));
                    }
                };

                $addEffect($original);

                $returnJournals = collect();

                if ($postedReturnIds->isNotEmpty()) {
                    $returnJournals = JournalEntry::query()
                        ->where('business_id', $businessId)
                        ->where('source_type', 'purchase_return')
                        ->whereIn('source_id', $postedReturnIds)
                        ->with('lines')
                        ->get();

                    foreach ($returnJournals as $returnJournal) {
                        $addEffect($returnJournal);
                    }
                }

                // ع6: party data per account — copy whatever the
                // original/return legs carried, and attach the
                // supplier to the payables leg even when the
                // original posting omitted it, so the supplier
                // subledger sees the reversal.
                $partyByAccount = [];
                foreach (array_merge([$original], $returnJournals->all()) as $entry) {
                    foreach ($entry->lines as $line) {
                        if ($line->party_id !== null) {
                            $partyByAccount[(int) $line->gl_account_id] = [(int) $line->party_id, $line->party_type];
                        }
                    }
                }
                $payablesAccount = AccountMappingResolver::accountFor($business, 'payables');
                if ($payablesAccount !== null) {
                    $partyByAccount[(int) $payablesAccount->getKey()] ??= [(int) $invoice->supplier_id, 'supplier'];
                }

                $journalLines = [];

                foreach ($effect as $account => $net) {
                    $net = $net->toScale(4, RoundingMode::HalfUp);

                    if ($net->isZero()) {
                        continue;
                    }

                    $amount = (string) $net->abs();

                    $journalLines[] = [
                        'gl_account_id' => (int) $account,
                        'debit' => $net->isNegative() ? $amount : '0.0000',
                        'credit' => $net->isPositive() ? $amount : '0.0000',
                        'party_id' => $partyByAccount[(int) $account][0] ?? null,
                        'party_type' => $partyByAccount[(int) $account][1] ?? null,
                    ];
                }

                $journal = null;

                if ($journalLines !== []) {
                    /** @var JournalEntry $journal */
                    $journal = app(PostingService::class)->post(
                        $business,
                        'purchase_invoice_reversal',
                        (int) $invoice->getKey(),
                        $invoice->document_number,
                        (string) $invoice->currency,
                        (string) $invoice->exchange_rate,
                        CarbonImmutable::now(),
                        $journalLines,
                        $invoice->branch_id !== null ? (int) $invoice->branch_id : null,
                        $actor,
                    );
                }

                // Stock: what the receipt brought in, minus what the
                // posted returns already took back, at the receipt cost.
                $reversedMovementIds = StockMovement::query()
                    ->where('business_id', $businessId)
                    ->whereNotNull('reversal_id')
                    ->pluck('reversal_id')
                    ->all();

                $returned = [];

                if ($postedReturnIds->isNotEmpty()) {
                    $returnLines = PurchaseReturnLine::query()
                        ->whereIn('purchase_return_id', $postedReturnIds)
                        ->get();

                    foreach ($returnLines as $returnLine) {
                        $key = $returnLine->product_id.':'.($returnLine->variant_id ?? 0);
                        $returned[$key] = ($returned[$key] ?? BigDecimal::zero())
                            ->plus(BigDecimal::of((string) $returnLine->base_quantity));
                    }
                }

                // ع8: reverse EACH original receipt movement at its
                // own warehouse and cost. Returned quantities are
                // consumed FIFO across that product's movements.
                $movementWriter = app(RecordStockMovementAction::class);
                $reversedBase = BigDecimal::zero();

                foreach ($invoiceMovements as $movement) {
                    if ($movement->reversal_id !== null || in_array($movement->getKey(), $reversedMovementIds, true)) {
                        continue;
                    }

                    $key = $movement->product_id.':'.($movement->variant_id ?? 0);
                    $base = BigDecimal::of((string) $movement->base_quantity);
                    $alreadyReturned = $returned[$key] ?? BigDecimal::zero();
                    $consumed = $alreadyReturned->isGreaterThan($base) ? $base : $alreadyReturned;
                    $returned[$key] = $alreadyReturned->minus($consumed);
                    $remaining = $base->minus($consumed);

                    if (! $remaining->isPositive()) {
                        continue;
                    }

                    $movementWriter($business, [
                        'warehouse_id' => (int) $movement->warehouse_id,
                        'product_id' => (int) $movement->product_id,
                        'variant_id' => $movement->variant_id,
                        'movement_type' => StockMovement::TYPE_PURCHASE_REVERSAL,
                        'source_type' => 'purchase_invoice_reversal',
                        'source_id' => (int) $invoice->getKey(),
                        'source_number' => $invoice->document_number,
                        'unit_id' => $movement->unit_id,
                        'unit_quantity' => (string) $remaining->negated()->toScale(3, RoundingMode::HalfUp),
                        'conversion_factor' => '1',
                        'unit_cost' => (string) $movement->unit_cost,
                    ], $actor);

                    $reversedBase = $reversedBase->plus($remaining);
                }

                // The money already paid stays with the business as
                // unapplied credit; only the allocation is reversed.
                PaymentAllocation::query()
                    ->whereIn('payment_id', DB::table('payments')->where('business_id', $businessId)->select('id'))
                    ->where('allocatable_type', 'purchase_invoice')
                    ->where('allocatable_id', (string) $invoice->getKey())
                    ->where('status', PaymentAllocation::STATUS_ACTIVE)
                    ->update(['status' => PaymentAllocation::STATUS_REVERSED]);

                ChequeAllocation::query()
                    ->whereIn('cheque_id', DB::table('cheques')->where('business_id', $businessId)->select('id'))
                    ->where('allocatable_type', 'purchase_invoice')
                    ->where('allocatable_id', (string) $invoice->getKey())
                    ->where('status', ChequeAllocation::STATUS_ACTIVE)
                    ->update(['status' => ChequeAllocation::STATUS_REVERSED]);

                $invoice->update([
                    'status' => PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL,
                    'cancelled_at' => CarbonImmutable::now(),
                    'cancel_reason' => $reason,
                    'cancelled_by' => $actor->getKey(),
                    'reversal_journal_entry_id' => $journal !== null ? $journal->getKey() : null,
                ]);

                AuditLogger::record('purchasing.invoice_cancelled', $invoice, [
                    'document_number' => $invoice->document_number,
                    'cancel_reason' => $reason,
                    'journal_entry_id' => $journal !== null ? $journal->getKey() : null,
                    'reversed_quantity' => (string) $reversedBase->toScale(3, RoundingMode::HalfUp),
                ], $actor, $businessId);

                if ($invoice->purchase_order_id !== null) {
                    $order = PurchaseOrder::query()
                        ->where('business_id', $businessId)
                        ->find($invoice->purchase_order_id);

                    if ($order !== null) {
                        app(PurchaseOrderStatusService::class)->refresh($order);
                    }
                }

                return $invoice->fresh();
            });
        });
    }
}
