<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Consignment\Services\ConsignmentLotService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Purchasing\Actions\CreatePurchaseReturnAction;
use App\Modules\Purchasing\Actions\PostPurchaseReturnAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a draft sales return (F8.9): the
 * goods come back (or are discarded) and
 * the receivable falls by the return's
 * total. One balanced journal: Dr sales
 * returns (net) + Dr VAT output / Cr
 * receivables; Dr inventory / Cr COGS at
 * the restock cost (restock/quarantine
 * only — damaged goods never come back,
 * so their cost stays in COGS). The
 * settlement decides what the customer
 * gets: credit (nothing more — the
 * receivable may go negative, and that
 * negative balance IS the credit),
 * refund (a cash-out payment from the
 * explicit account, via
 * RefundSalesReturnAction, in the same
 * transaction) or offset (the credit
 * applies to another posted invoice of
 * the same customer). The posting runs
 * under the F6.9 deadlock retry (ADR-006:
 * the customer row, then the stock
 * balances ascending). Re-posting refuses
 * (the status guard is the idempotency).
 *
 * @param  array{settlement?: string, cash_account_id?: int|null, payment_method_id?: int|null, applied_to_invoice_id?: int|null, notes?: string|null}  $data
 */
final class PostSalesReturnAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var array{settlement?: string, cash_account_id?: int|null, payment_method_id?: int|null, applied_to_invoice_id?: int|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $salesReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $salesReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_foreign'),
            ]);
        }

        if (! $salesReturn->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('sales.return_not_draft'),
            ]);
        }

        $lines = $salesReturn->lines()->with('product')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $settlement = $data['settlement'] ?? SalesReturn::SETTLEMENT_CREDIT;

        if (! in_array($settlement, SalesReturn::SETTLEMENTS, true)) {
            throw ValidationException::withMessages([
                'settlement' => trans('sales.return_settlement_unknown'),
            ]);
        }

        $customer = $salesReturn->customer;

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.customer_foreign'),
            ]);
        }

        // A walk-in has no credit balance to
        // leave the money as — the refund is
        // the only settlement that makes
        // sense for them.
        if ($customer->is_walk_in && $settlement !== SalesReturn::SETTLEMENT_REFUND) {
            throw ValidationException::withMessages([
                'settlement' => trans('sales.return_walkin_refund_only'),
            ]);
        }

        // A no-invoice return has no paid
        // amount to refund — the money stays
        // as the customer's credit (or
        // offsets another invoice).
        if (! $salesReturn->isLinked() && $settlement === SalesReturn::SETTLEMENT_REFUND) {
            throw ValidationException::withMessages([
                'settlement' => trans('sales.return_refund_unlinked_refused'),
            ]);
        }

        $target = null;
        $applied = BigDecimal::zero();

        if ($settlement === SalesReturn::SETTLEMENT_OFFSET) {
            $targetId = $data['applied_to_invoice_id'] ?? null;

            if ($targetId === null) {
                throw ValidationException::withMessages([
                    'applied_to_invoice_id' => trans('sales.return_offset_invoice_required'),
                ]);
            }

            $target = SalesInvoice::query()
                ->where('business_id', $businessId)
                ->find((int) $targetId);

            if ($target === null
                || ! $target->isPosted()
                || (int) $target->customer_id !== (int) $salesReturn->customer_id
                || (int) $target->getKey() === (int) ($salesReturn->sales_invoice_id ?? 0)
            ) {
                throw ValidationException::withMessages([
                    'applied_to_invoice_id' => trans('sales.return_offset_invoice_foreign'),
                ]);
            }

            $targetOutstanding = BigDecimal::of($target->outstandingAmount());

            if ($targetOutstanding->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'applied_to_invoice_id' => trans('sales.return_offset_nothing_outstanding'),
                ]);
            }

            $total = BigDecimal::of($salesReturn->total_amount);
            $applied = $total->isLessThan($targetOutstanding) ? $total : $targetOutstanding;
        }

        if ($settlement === SalesReturn::SETTLEMENT_REFUND
            && (($data['cash_account_id'] ?? null) === null || ($data['payment_method_id'] ?? null) === null)
        ) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('sales.return_refund_account_required'),
            ]);
        }

        $total = BigDecimal::of($salesReturn->total_amount);
        $taxValue = BigDecimal::zero();
        $cogsValue = BigDecimal::zero();

        // F15.3 D5: a return of a consignment sale. The
        // goods go back to the consignment warehouse
        // (restock only — a quarantine or damaged
        // disposition would move the consignor's stock
        // into our warehouse), the lots are restored, and
        // the payable is reversed through a purchase
        // return on the linked consignment purchase
        // invoice. The sales journal carries NO cost lines
        // — the COGS was charged on the purchase invoice.
        $invoice = $salesReturn->invoice;
        $isConsignment = $invoice !== null && $invoice->consignment_purchase_invoice_id !== null;

        if ($isConsignment && $salesReturn->disposition !== SalesReturn::DISPOSITION_RESTOCK) {
            throw ValidationException::withMessages([
                'disposition' => trans('consignment.return_disposition_restock'),
            ]);
        }

        foreach ($lines as $line) {
            $taxValue = $taxValue->plus(BigDecimal::of($line->tax_amount));

            if ($salesReturn->disposition !== SalesReturn::DISPOSITION_DAMAGED && ! $isConsignment) {
                $cogsValue = $cogsValue->plus(
                    BigDecimal::of($line->cost_snapshot)->multipliedBy(BigDecimal::of($line->base_quantity)),
                );
            }
        }

        $netValue = $total->minus($taxValue);

        return DeadlockRetry::run(function () use ($business, $salesReturn, $data, $actor, $businessId, $lines, $settlement, $target, $applied, $total, $taxValue, $cogsValue, $netValue, $isConsignment): SalesReturn {
            return DB::transaction(function () use ($business, $salesReturn, $data, $actor, $businessId, $lines, $settlement, $target, $applied, $total, $taxValue, $cogsValue, $netValue, $isConsignment): SalesReturn {
                $salesReturn->customer()->lockForUpdate()->first();

                $keys = [];

                if ($salesReturn->disposition !== SalesReturn::DISPOSITION_DAMAGED) {
                    $targetWarehouse = $salesReturn->disposition === SalesReturn::DISPOSITION_QUARANTINE
                        ? (int) $salesReturn->quarantine_warehouse_id
                        : (int) $salesReturn->warehouse_id;

                    foreach ($lines as $line) {
                        $keys[] = [
                            $targetWarehouse,
                            (int) $line->product_id,
                            $line->variant_id !== null ? (int) $line->variant_id : null,
                        ];
                    }
                }

                StockBalanceLocker::lockKeys($business, $keys);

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

                $movementWriter = app(RecordStockMovementAction::class);

                if ($salesReturn->disposition !== SalesReturn::DISPOSITION_DAMAGED) {
                    $targetWarehouse = $salesReturn->disposition === SalesReturn::DISPOSITION_QUARANTINE
                        ? (int) $salesReturn->quarantine_warehouse_id
                        : (int) $salesReturn->warehouse_id;

                    foreach ($lines as $line) {
                        // A positive quantity: the
                        // goods come back into the
                        // warehouse (or the quarantine
                        // warehouse).
                        $movementWriter($business, [
                            'warehouse_id' => $targetWarehouse,
                            'product_id' => (int) $line->product_id,
                            'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                            'movement_type' => StockMovement::TYPE_SALES_RETURN,
                            'source_type' => 'sales_return',
                            'source_id' => (int) $salesReturn->getKey(),
                            'source_number' => $salesReturn->document_number,
                            'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                            'unit_quantity' => (string) $line->unit_quantity,
                            'conversion_factor' => (string) $line->conversion_factor_snapshot,
                            'unit_cost' => (string) $line->cost_snapshot,
                        ], $actor);
                    }
                }

                $journalLines = [
                    [
                        'gl_account_id' => (int) $salesReturnsAccount->getKey(),
                        'debit' => $netValue->toScale(2, RoundingMode::HalfUp)->__toString(),
                        'credit' => '0.0000',
                    ],
                    [
                        'gl_account_id' => (int) $receivablesAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $total->toScale(2, RoundingMode::HalfUp)->__toString(),
                    ],
                ];

                if ($taxValue->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $vatAccount->getKey(),
                        'debit' => $taxValue->toScale(2, RoundingMode::HalfUp)->__toString(),
                        'credit' => '0.0000',
                    ];
                }

                if ($cogsValue->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $inventoryAccount->getKey(),
                        'debit' => $cogsValue->toScale(4, RoundingMode::HalfUp)->__toString(),
                        'credit' => '0.0000',
                    ];
                    $journalLines[] = [
                        'gl_account_id' => (int) $cogsAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $cogsValue->toScale(4, RoundingMode::HalfUp)->__toString(),
                    ];
                }

                // F14.3: the return journal posts in the invoice's
                // currency + stored rate — posting foreign amounts
                // at rate 1 misstates the receivable GL in base.
                // A no-invoice return falls back to base/1.
                $invoice = $salesReturn->invoice;

                app(PostingService::class)->post(
                    $business,
                    'sales_return',
                    (int) $salesReturn->getKey(),
                    $salesReturn->document_number,
                    $invoice !== null ? (string) $invoice->currency : $business->base_currency,
                    $invoice !== null ? (string) $invoice->exchange_rate : '1.0000',
                    CarbonImmutable::now(),
                    $journalLines,
                    $salesReturn->branch_id,
                    $actor,
                );

                $salesReturn->update([
                    'status' => SalesReturn::STATUS_POSTED,
                    'settlement' => $settlement,
                    'applied_to_invoice_id' => $target !== null ? $target->getKey() : null,
                    'applied_amount' => (string) $applied->toScale(4, RoundingMode::HalfUp),
                ]);

                if ($isConsignment) {
                    // F15.3 D5: the payable reversal. The
                    // lots are restored first (the goods
                    // are back), then a purchase return is
                    // created + posted against the linked
                    // consignment purchase invoice at the
                    // agreed cost — Dr Payables / Cr COGS,
                    // no stock movement (the sales return
                    // already restocked the warehouse).
                    $purchaseInvoice = PurchaseInvoice::query()
                        ->where('business_id', $businessId)
                        ->findOrFail((int) $salesReturn->invoice->consignment_purchase_invoice_id);

                    $lotService = app(ConsignmentLotService::class);

                    // The returned quantity is restored to
                    // the lots it was consumed from, and the
                    // same allocation drives the purchase
                    // return: one line per purchase-invoice
                    // line (each names its lot), so a return
                    // spanning two lots reverses both at
                    // their own agreed cost.
                    $returnLines = [];

                    foreach ($lines as $line) {
                        $allocation = $lotService->restore(
                            (int) $line->sales_invoice_line_id,
                            (string) $line->base_quantity,
                        );

                        foreach ($allocation as $lotId => $quantity) {
                            $purchaseLine = PurchaseInvoiceLine::query()
                                ->where('purchase_invoice_id', $purchaseInvoice->getKey())
                                ->where('consignment_receipt_line_id', $lotId)
                                ->first();

                            if ($purchaseLine === null) {
                                throw ValidationException::withMessages([
                                    'lines' => trans('consignment.purchase_line_missing'),
                                ]);
                            }

                            // The unit is the BASE unit (factor
                            // 1): the quantity is already a base
                            // quantity, so the resolver must not
                            // apply a unit conversion.
                            $returnLines[] = [
                                'purchase_invoice_line_id' => (int) $purchaseLine->getKey(),
                                'product_id' => (int) $line->product_id,
                                'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                                'unit_id' => null,
                                'unit_quantity' => $quantity,
                            ];
                        }
                    }

                    $purchaseReturn = app(CreatePurchaseReturnAction::class)($business, $purchaseInvoice, [
                        'supplier_id' => (int) $purchaseInvoice->supplier_id,
                        'warehouse_id' => (int) $salesReturn->warehouse_id,
                        'disposition' => PurchaseReturn::DISPOSITION_RESTOCK,
                        'reason' => 'sales return '.$salesReturn->document_number,
                        'lines' => $returnLines,
                    ], $actor);

                    app(PostPurchaseReturnAction::class)($business, $purchaseReturn, $actor);
                }

                if ($settlement === SalesReturn::SETTLEMENT_REFUND) {
                    app(RefundSalesReturnAction::class)($business, $salesReturn->fresh(), [
                        'cash_account_id' => (int) $data['cash_account_id'],
                        'payment_method_id' => (int) $data['payment_method_id'],
                        'notes' => $data['notes'] ?? null,
                    ], $actor);
                }

                AuditLogger::record('sales.return_posted', $salesReturn, [
                    'status' => ['old' => 'draft', 'new' => 'posted'], 'posted_by' => $salesReturn->posted_by,
                    'document_number' => $salesReturn->document_number,
                    'settlement' => $settlement,
                ], $actor, $businessId);

                return $salesReturn->fresh();
            });
        });
    }
}
