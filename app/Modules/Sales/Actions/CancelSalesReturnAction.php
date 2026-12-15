<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Models\SalesReturn;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a posted sales return by reversal — the same shape as
 * CancelSalesInvoiceAction (F8.10), pointed at the return:
 *
 *  - the goods the customer brought back leave the warehouse again
 *    (a `sales_return_reversal` outflow at the line's cost snapshot,
 *    restock and quarantine only: damaged goods never came back, so
 *    there is nothing to take out);
 *  - the posting journal is reversed line for line (Dr receivables /
 *    Cr sales returns / Cr VAT, and Cr inventory / Dr COGS), which is
 *    what puts the receivable back and undoes the customer's credit;
 *  - a refund that was paid out with the return is reversed through
 *    ReversePaymentAction, so the cash comes back in;
 *  - the header keeps its history: status cancelled, the reason, who
 *    and when, and the reversal journal's id.
 *
 * The action refuses a return whose goods already left again (a
 * negative balance) and a consignment return (its payable was
 * reversed through a purchase return; correcting that is a separate
 * document, not a silent reversal).
 *
 * @param  array{reason?: string}  $data
 */
final class CancelSalesReturnAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var array{reason?: string} $data */
        /** @var User $actor */
        [$business, $salesReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $salesReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_foreign'),
            ]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => trans('sales.cancel_reason_required'),
            ]);
        }

        if (! $salesReturn->isPosted()) {
            throw ValidationException::withMessages([
                'return' => $salesReturn->isCancelled()
                    ? trans('sales.return_already_cancelled')
                    : trans('sales.return_not_posted'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $salesReturn, $reason, $actor, $businessId): SalesReturn {
            return DB::transaction(function () use ($business, $salesReturn, $reason, $actor, $businessId): SalesReturn {
                // ADR-006 order: the customer row, then the stock
                // balances ascending, then the journal insert.
                $salesReturn->customer()->lockForUpdate()->first();

                $salesReturn = $salesReturn->fresh() ?? $salesReturn;

                if (! $salesReturn->isPosted()) {
                    throw ValidationException::withMessages([
                        'return' => $salesReturn->isCancelled()
                            ? trans('sales.return_already_cancelled')
                            : trans('sales.return_not_posted'),
                    ]);
                }

                // An exchange sale points back at this return: undoing
                // the return would leave the exchange unexplained.
                if ($salesReturn->exchange_invoice_id !== null) {
                    throw ValidationException::withMessages([
                        'return' => trans('sales.cancel_return_exchange_refused'),
                    ]);
                }

                $invoice = $salesReturn->invoice;

                if ($invoice !== null && $invoice->consignment_purchase_invoice_id !== null) {
                    throw ValidationException::withMessages([
                        'return' => trans('consignment.cancel_refused'),
                    ]);
                }

                $lines = $salesReturn->lines()->orderBy('id')->get();

                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.lines_empty'),
                    ]);
                }

                $restocks = $salesReturn->disposition !== SalesReturn::DISPOSITION_DAMAGED;

                $keys = [];

                if ($restocks) {
                    $warehouseId = $salesReturn->disposition === SalesReturn::DISPOSITION_QUARANTINE
                        ? (int) $salesReturn->quarantine_warehouse_id
                        : (int) $salesReturn->warehouse_id;

                    foreach ($lines as $line) {
                        $keys[] = [
                            $warehouseId,
                            (int) $line->product_id,
                            $line->variant_id !== null ? (int) $line->variant_id : null,
                        ];
                    }
                }

                StockBalanceLocker::lockKeys($business, $keys);

                $total = BigDecimal::of((string) $salesReturn->total_amount);
                $taxValue = BigDecimal::of((string) $salesReturn->tax_amount);
                $netValue = $total->minus($taxValue);

                $cogsValue = BigDecimal::zero();

                if ($restocks) {
                    foreach ($lines as $line) {
                        $cogsValue = $cogsValue->plus(
                            BigDecimal::of((string) $line->cost_snapshot)
                                ->multipliedBy(BigDecimal::of((string) $line->base_quantity)),
                        );
                    }
                }

                $cogsValue = $cogsValue->toScale(4, RoundingMode::HalfUp);

                // The goods go back out. A negative quantity on the
                // reversal type: the ledger keeps both sides.
                if ($restocks) {
                    $warehouseId = $salesReturn->disposition === SalesReturn::DISPOSITION_QUARANTINE
                        ? (int) $salesReturn->quarantine_warehouse_id
                        : (int) $salesReturn->warehouse_id;

                    $movementWriter = app(RecordStockMovementAction::class);

                    foreach ($lines as $line) {
                        $movementWriter($business, [
                            'warehouse_id' => $warehouseId,
                            'product_id' => (int) $line->product_id,
                            'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                            'movement_type' => StockMovement::TYPE_SALES_RETURN_REVERSAL,
                            'source_type' => 'sales_return',
                            'source_id' => (int) $salesReturn->getKey(),
                            'source_number' => $salesReturn->document_number,
                            'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                            'unit_quantity' => (string) BigDecimal::of((string) $line->unit_quantity)->negated(),
                            'conversion_factor' => (string) $line->conversion_factor_snapshot,
                            'unit_cost' => (string) $line->cost_snapshot,
                        ], $actor);
                    }
                }

                $salesReturnsAccount = AccountMappingResolver::accountFor($business, 'sales_returns');
                $vatAccount = AccountMappingResolver::accountFor($business, 'vat_output');
                $receivablesAccount = AccountMappingResolver::accountFor($business, 'receivables');
                $inventoryAccount = AccountMappingResolver::accountFor($business, 'inventory');
                $cogsAccount = AccountMappingResolver::accountFor($business, 'cogs');

                foreach ([
                    'sales_returns' => $salesReturnsAccount,
                    'vat_output' => $vatAccount,
                    'receivables' => $receivablesAccount,
                    'inventory' => $inventoryAccount,
                    'cogs' => $cogsAccount,
                ] as $role => $account) {
                    if ($account === null) {
                        throw ValidationException::withMessages([
                            'return' => trans('sales.post_unmapped_role', ['role' => $role]),
                        ]);
                    }
                }

                // The mirror of the posting journal: every side swaps.
                $journalLines = [
                    [
                        'gl_account_id' => (int) $receivablesAccount->getKey(),
                        'debit' => $total->toScale(2, RoundingMode::HalfUp)->__toString(),
                        'credit' => '0.0000',
                    ],
                    [
                        'gl_account_id' => (int) $salesReturnsAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $netValue->toScale(2, RoundingMode::HalfUp)->__toString(),
                    ],
                ];

                if ($taxValue->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $vatAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $taxValue->toScale(2, RoundingMode::HalfUp)->__toString(),
                    ];
                }

                if ($cogsValue->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $inventoryAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $cogsValue->toScale(4, RoundingMode::HalfUp)->__toString(),
                    ];
                    $journalLines[] = [
                        'gl_account_id' => (int) $cogsAccount->getKey(),
                        'debit' => $cogsValue->toScale(4, RoundingMode::HalfUp)->__toString(),
                        'credit' => '0.0000',
                    ];
                }

                $journal = app(PostingService::class)->post(
                    $business,
                    'sales_return_reversal',
                    (int) $salesReturn->getKey(),
                    $salesReturn->document_number.'-R',
                    $invoice !== null ? (string) $invoice->currency : $business->base_currency,
                    $invoice !== null ? (string) $invoice->exchange_rate : '1.0000',
                    CarbonImmutable::now(),
                    $journalLines,
                    $salesReturn->branch_id,
                    $actor,
                );

                // A refund paid out with the return comes back in: the
                // reversal is its own payment, linked to this return.
                if ($salesReturn->settlement === SalesReturn::SETTLEMENT_REFUND
                    && $salesReturn->refund_payment_id !== null
                ) {
                    $refund = Payment::query()
                        ->where('business_id', $businessId)
                        ->find((int) $salesReturn->refund_payment_id);

                    if ($refund !== null && $refund->status === Payment::STATUS_POSTED) {
                        app(ReversePaymentAction::class)($business, $refund, $actor);
                    }
                }

                $salesReturn->update([
                    'status' => SalesReturn::STATUS_CANCELLED,
                    'cancelled_at' => CarbonImmutable::now(),
                    'cancel_reason' => $reason,
                    'cancelled_by' => (int) $actor->getKey(),
                    'reversal_journal_entry_id' => (int) $journal->getKey(),
                ]);

                AuditLogger::record('sales.return_cancelled', $salesReturn, [
                    'status' => ['old' => SalesReturn::STATUS_POSTED, 'new' => SalesReturn::STATUS_CANCELLED],
                    'document_number' => $salesReturn->document_number,
                    'reason' => $reason,
                ], $actor, $businessId);

                return $salesReturn->fresh();
            });
        });
    }
}
