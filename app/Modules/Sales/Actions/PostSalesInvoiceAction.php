<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Consignment\Actions\PostConsignmentPurchaseAction;
use App\Modules\Consignment\Services\ConsignmentLotService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CutCableRollAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CreditControlService;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesCurrencyConverter;
use App\Modules\Sales\Services\SalesPricingService;
use App\Modules\Tax\Actions\AssessStampDutyAction;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a DRAFT sales invoice (F8.2).
 * In ONE transaction (wrapped in the F6.9
 * deadlock retry, balance keys locked first
 * in ascending order) it:
 *
 * 1. recomputes every amount from the stored
 *    lines (the posted values win over the
 *    draft's — a price or tax rate may have
 *    changed);
 * 2. snapshots the average cost per line and
 *    cuts any linked cable rolls;
 * 3. writes one `sale_issue` stock movement
 *    per line (the movement's unit_cost is
 *    the cost snapshot, so the F6.7 average
 *    relieves exactly what the journal
 *    charges to COGS);
 * 4. posts ONE balanced journal: Dr
 *    receivables (the invoice total) / Cr
 *    sales (net) + Cr VAT output; Dr COGS /
 *    Cr inventory;
 * 5. marks the invoice posted with its
 *    idempotency key + request hash.
 *
 * Payment is NOT recorded here — the
 * checkout action records the receipt
 * against the posted invoice right after.
 *
 * Idempotency (E8.5): posting the same
 * invoice with the same key + hash returns
 * the posted invoice; a different payload
 * refuses with 409. A mid-post failure
 * rolls the whole transaction back — no
 * movement, no journal, the invoice stays
 * a draft.
 */
final class PostSalesInvoiceAction extends Action
{
    public function __construct(
        private readonly SalesPricingService $pricing,
        private readonly PriceApprovalService $priceApprovals,
        private readonly CreditControlService $credit,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesInvoice $invoice */
        /** @var string $idempotencyKey */
        /** @var User $actor */
        [$business, $invoice, $idempotencyKey, $actor] = $args;

        /** @var array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null $approval */
        $approval = $args[4] ?? null;

        // The amount being paid in the same
        // operation (the checkout passes its
        // splits total; a plain post pays
        // nothing). The credit created is the
        // total minus this amount.
        $payingNow = $args[5] ?? '0.0000';

        // The amount an exchange return
        // applies to this invoice in the same
        // operation (F8.9) — it settles
        // credit, it does not create it.
        $offsetAmount = $args[6] ?? '0.0000';

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.invoice_foreign'),
            ]);
        }

        if ($invoice->isPosted()) {
            if ($invoice->idempotency_key === $idempotencyKey
                && $invoice->request_hash === $this->requestHash($invoice, $idempotencyKey)
            ) {
                return $invoice;
            }

            throw ValidationException::withMessages([
                'idempotency_key' => trans('sales.post_conflict'),
            ]);
        }

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.not_draft'),
            ]);
        }

        if ($invoice->warehouse_id === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('sales.warehouse_required'),
            ]);
        }

        $warehouse = Warehouse::query()->where('business_id', $businessId)->find((int) $invoice->warehouse_id);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('sales.warehouse_foreign'),
            ]);
        }

        $isConsignment = $warehouse->isConsignment();

        if ($isConsignment) {
            // F15.3 D1/D9: a consignment sale sells the
            // consignor's stock, in the base currency only.
            if ($warehouse->supplier === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('consignment.warehouse_no_supplier'),
                ]);
            }

            $baseCurrency = $business->settings !== null && $business->settings->currency !== ''
                ? (string) $business->settings->currency
                : 'EGP';

            if ($invoice->currency !== $baseCurrency) {
                throw ValidationException::withMessages([
                    'currency' => trans('consignment.foreign_currency'),
                ]);
            }
        }

        $lines = $invoice->lines()->with('product')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $invoice, $idempotencyKey, $actor, $businessId, $lines, $approval, $payingNow, $offsetAmount, $warehouse, $isConsignment): SalesInvoice {
            return DB::transaction(function () use ($business, $invoice, $idempotencyKey, $actor, $businessId, $lines, $approval, $payingNow, $offsetAmount, $warehouse, $isConsignment): SalesInvoice {
                // ADR-006 sales order: (1) the
                // document number was allocated at
                // creation; (2) the customer row;
                // (3) the stock balances, ascending;
                // (4) the journal insert.
                $invoice->customer()->lockForUpdate()->first();

                $keys = [];

                foreach ($lines as $line) {
                    $keys[] = [
                        (int) $invoice->warehouse_id,
                        (int) $line->product_id,
                        $line->variant_id !== null ? (int) $line->variant_id : null,
                    ];
                }

                StockBalanceLocker::lockKeys($business, $keys);

                // The recompute reads the STORED
                // lines: an overridden unit price
                // and an amount discount are
                // re-applied as stored (never
                // re-derived from the price list
                // for an overridden line); normal
                // lines keep today's re-resolve
                // behaviour. The stored discount
                // amount is the computed line
                // discount — for an amount-type
                // line that IS the entered value
                // (clamped to the gross at draft
                // time, and again here if the
                // gross shrank).
                $pricingLines = [];

                foreach ($lines as $line) {
                    $pricingLines[] = [
                        'product_id' => (int) $line->product_id,
                        'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                        'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : 0,
                        'unit_quantity' => (string) $line->unit_quantity,
                        'discount_percent' => (string) $line->discount_percent,
                        'discount_type' => (string) ($line->discount_type ?? 'percent'),
                        'discount_amount' => (string) abs((float) $line->discount_amount),
                        'adjustment_direction' => (string) ($line->adjustment_direction ?? 'discount'),
                        'unit_price_override' => $line->unit_price_override !== null ? (string) $line->unit_price_override : null,
                        'is_tax_inclusive' => (bool) $line->is_tax_inclusive,
                        'use_last_price' => (bool) $line->use_last_price,
                        'cable_roll_id' => $line->cable_roll_id !== null ? (int) $line->cable_roll_id : null,
                    ];
                }

                // F14.6: the posting recomputes the draft — the engine
                // works in base, so the stored discount (in the invoice
                // currency) is converted to base first, and the
                // recomputed amounts are converted back to the invoice
                // currency at the STORED rate after. The credit check
                // and the stamp duty both run on the BASE total; the
                // amounts being paid in the same operation are in the
                // invoice currency, so they are converted to base too.
                // Without the conversion a foreign draft would post
                // its base amounts as if they were foreign. A percent
                // discount re-applies to the recomputed subtotal; an
                // amount discount (or a legacy draft's stored computed
                // amount) is converted to base.
                $converter = app(SalesCurrencyConverter::class);
                $storedRate = (string) $invoice->exchange_rate;

                $discountPercentForCompute = null;
                $discountForCompute = '0';

                if ($invoice->invoice_discount_type === 'percent') {
                    $discountPercentForCompute = (string) $invoice->invoice_discount_value;
                } else {
                    $discountForCompute = $invoice->invoice_discount_type === 'amount'
                        ? (string) $invoice->invoice_discount_value
                        : (string) abs((float) $invoice->discount_amount);

                    if ($storedRate !== '1.00000000') {
                        $discountForCompute = $converter->toBase($discountForCompute, $storedRate);
                    }
                }

                $computed = $this->pricing->compute(
                    $business,
                    $invoice->customer,
                    $pricingLines,
                    $discountPercentForCompute,
                    $discountForCompute,
                    (bool) $invoice->is_tax_inclusive,
                    CarbonImmutable::today(),
                    $actor,
                    (int) $invoice->warehouse_id,
                    null,
                    null,
                    (string) ($invoice->invoice_adjustment_direction ?? 'discount'),
                );

                $baseTotal = $computed['total'];

                if ($storedRate !== '1.00000000') {
                    $computed = $converter->convertComputed($computed, $storedRate);
                }

                // F8.5: a violation at posting needs
                // an approval — an approved override
                // granted at the draft's creation
                // satisfies it; otherwise a fresh
                // approval can be supplied here.
                if ($computed['violations'] !== [] && ! $this->priceApprovals->hasApprovedOverride($business, $invoice)) {
                    $approvalResult = $this->priceApprovals->verifyIfNeeded($business, $actor, $computed['violations'], $approval);

                    if ($approvalResult !== null) {
                        $this->priceApprovals->recordApproval($business, $actor, $approvalResult[0], $invoice, $approvalResult[1]);
                    }
                }

                // خ7: zero AND negative totals refused at posting
                // (a draft may sit at zero, it may not post).
                if (! BigDecimal::of($computed['total'])->isPositive()) {
                    throw ValidationException::withMessages([
                        'total' => trans('sales.checkout_zero_total'),
                    ]);
                }

                // F8.6: the credit control. The
                // new credit is the recomputed
                // total minus what is being paid
                // in the same operation — a fully
                // paid sale creates no credit and
                // is never checked. A recorded
                // credit override satisfies the
                // violations; otherwise a fresh
                // approval can be supplied here.
                // (The check's warnings are for
                // the preview only; the post
                // enforces, it does not warn.)
                [, $creditViolations] = $this->credit->check(
                    $business,
                    $invoice->customer,
                    $baseTotal,
                    $storedRate !== '1.00000000' ? $converter->toBase((string) $payingNow, $storedRate) : (string) $payingNow,
                    CarbonImmutable::today(),
                    $storedRate !== '1.00000000' ? $converter->toBase((string) $offsetAmount, $storedRate) : (string) $offsetAmount,
                );

                if ($creditViolations !== [] && ! $this->credit->hasApprovedOverride($business, $invoice)) {
                    $creditApproval = $this->credit->verifyIfNeeded($business, $actor, $creditViolations, $approval);

                    if ($creditApproval !== null) {
                        $this->credit->recordApproval($business, $actor, $creditApproval[0], $invoice, $creditApproval[1]);
                    }
                }

                $inventoryAccount = AccountMappingResolver::accountFor($business, 'inventory');
                $salesAccount = AccountMappingResolver::accountFor($business, 'sales');
                $vatAccount = AccountMappingResolver::accountFor($business, 'vat_output');
                $cogsAccount = AccountMappingResolver::accountFor($business, 'cogs');
                $receivablesAccount = AccountMappingResolver::accountFor($business, 'receivables');

                foreach ([
                    'inventory' => $inventoryAccount,
                    'sales' => $salesAccount,
                    'vat_output' => $vatAccount,
                    'cogs' => $cogsAccount,
                    'receivables' => $receivablesAccount,
                ] as $role => $account) {
                    if ($account === null) {
                        throw ValidationException::withMessages([
                            'invoice' => trans('sales.post_unmapped_role', ['role' => $role]),
                        ]);
                    }
                }

                // The recomputed values replace the
                // draft's (a price or tax rate may
                // have changed since the draft was
                // written). The cost snapshot is the
                // average cost per BASE unit at
                // posting time — 0.0000 when the
                // item was never stocked. A cable
                // line snapshots its ROLL's cost per
                // meter instead: the roll is the
                // actual goods sold.
                $cogsTotal = BigDecimal::zero();
                $rolls = [];
                $consignmentLines = [];

                foreach ($computed['lines'] as $index => $computedLine) {
                    $line = $lines[$index];

                    if ($isConsignment) {
                        // F15.3 D3: cable rolls are owned
                        // stock — no lot model for them in v1.
                        if ($line->cable_roll_id !== null) {
                            throw ValidationException::withMessages([
                                'lines' => trans('consignment.cable_refused'),
                            ]);
                        }

                        // The lots are consumed FIFO; the
                        // line's cost snapshot is the
                        // FIFO-weighted agreed cost (NOT the
                        // average), so the return path can
                        // reverse exactly what was charged.
                        // The COGS posts on the consignment
                        // purchase invoice, not here — the
                        // sales journal has no COGS lines.
                        $consumed = app(ConsignmentLotService::class)->consume(
                            $businessId,
                            (int) $invoice->warehouse_id,
                            (int) $line->product_id,
                            $line->variant_id !== null ? (int) $line->variant_id : null,
                            (string) $line->base_quantity,
                            (int) $line->getKey(),
                        );

                        $costSnapshot = BigDecimal::of($consumed['weighted_cost']);

                        // One purchase-invoice line per lot
                        // drawn — the payable is exact per
                        // lot (no weighted-average rounding),
                        // and each line names its lot so a
                        // customer return can reverse it lot
                        // by lot.
                        foreach ($consumed['drawn'] as $draw) {
                            $consignmentLines[] = [
                                'product_id' => (int) $line->product_id,
                                'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                                'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                                'base_quantity' => $draw['quantity'],
                                'agreed_unit_cost' => $draw['agreed_unit_cost'],
                                'consignment_receipt_line_id' => (int) $draw['lot']->getKey(),
                            ];
                        }
                    } elseif ($line->cable_roll_id !== null) {
                        $roll = CableRoll::query()
                            ->where('business_id', $businessId)
                            ->find((int) $line->cable_roll_id);

                        if ($roll === null) {
                            throw ValidationException::withMessages([
                                'lines' => trans('sales.roll_foreign'),
                            ]);
                        }

                        $rolls[$index] = $roll;
                        $costSnapshot = BigDecimal::of($roll->cost_per_meter);
                    } else {
                        $balance = StockBalance::query()
                            ->where('business_id', $businessId)
                            ->where('warehouse_id', (int) $invoice->warehouse_id)
                            ->where('product_id', (int) $line->product_id)
                            ->where('variant_key', $line->variant_id !== null ? (int) $line->variant_id : 0)
                            ->first();

                        $costSnapshot = $balance !== null
                            ? BigDecimal::of($balance->average_cost)
                            : BigDecimal::zero();
                    }

                    if (! $isConsignment) {
                        $cogsTotal = $cogsTotal->plus(
                            $costSnapshot->multipliedBy(BigDecimal::of($line->base_quantity))
                        );
                    }

                    $line->update([
                        'allocated_discount_amount' => $computedLine['allocated_invoice_discount'],
                        'tax_amount' => $computedLine['tax'],
                        'line_total' => $computedLine['line_total'],
                        'cost_snapshot' => (string) $costSnapshot->toScale(4, RoundingMode::HalfUp),
                    ]);
                }

                $invoice->update([
                    'discount_amount' => $computed['invoice_discount_total'],
                    'subtotal_amount' => $computed['net_total'],
                    'tax_amount' => $computed['tax_total'],
                    'total_amount' => $computed['total'],
                ]);

                $movementWriter = app(RecordStockMovementAction::class);

                foreach ($computed['lines'] as $index => $computedLine) {
                    $line = $lines[$index];

                    // A cable line leaves stock through
                    // the CUT itself (the cut writes a
                    // negative `cable_cut` movement at
                    // the roll's cost) — writing a
                    // `sale_issue` as well would count
                    // the same length twice.
                    if (isset($rolls[$index])) {
                        app(CutCableRollAction::class)($rolls[$index], [
                            'length_m' => (string) $line->base_quantity,
                            'source_type' => 'sales_invoice',
                            'source_id' => (int) $invoice->getKey(),
                            'source_number' => $invoice->document_number,
                        ], $actor);

                        continue;
                    }

                    // The signed quantity is negative
                    // (an outflow); the movement action
                    // refuses an oversell unless the
                    // business allows negative stock.
                    $movementWriter($business, [
                        'warehouse_id' => (int) $invoice->warehouse_id,
                        'product_id' => (int) $line->product_id,
                        'variant_id' => $line->variant_id,
                        'movement_type' => StockMovement::TYPE_SALE_ISSUE,
                        'source_type' => 'sales_invoice',
                        'source_id' => (int) $invoice->getKey(),
                        'source_number' => $invoice->document_number,
                        'unit_id' => $line->unit_id,
                        'unit_quantity' => (string) BigDecimal::of($line->unit_quantity)->negated()->toScale(3, RoundingMode::HalfUp),
                        'conversion_factor' => (string) $line->conversion_factor_snapshot,
                        'unit_cost' => (string) $line->cost_snapshot,
                    ], $actor);
                }

                $journalLines = [
                    [
                        'gl_account_id' => (int) $receivablesAccount->getKey(),
                        'debit' => $computed['total'],
                        'credit' => '0.0000',
                    ],
                    [
                        'gl_account_id' => (int) $salesAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $computed['net_total'],
                    ],
                ];

                if (BigDecimal::of($computed['tax_total'])->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $vatAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $computed['tax_total'],
                    ];
                }

                if ($cogsTotal->isPositive()) {
                    // F14.6: the cost snapshot is a BASE amount — the
                    // journal lines are in the invoice currency, so
                    // the COGS is converted at the stored rate (the
                    // base comes back exact through the posting).
                    $cogsForeign = $storedRate !== '1.00000000'
                        ? $converter->fromBase((string) $cogsTotal->toScale(4, RoundingMode::HalfUp), $storedRate)
                        : (string) $cogsTotal->toScale(4, RoundingMode::HalfUp);

                    $journalLines[] = [
                        'gl_account_id' => (int) $cogsAccount->getKey(),
                        'debit' => $cogsForeign,
                        'credit' => '0.0000',
                    ];
                    $journalLines[] = [
                        'gl_account_id' => (int) $inventoryAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $cogsForeign,
                    ];
                }

                /** @var JournalEntry $journal */
                $journal = app(PostingService::class)->post(
                    $business,
                    'sales_invoice',
                    (int) $invoice->getKey(),
                    $invoice->document_number,
                    $invoice->currency,
                    (string) $invoice->exchange_rate,
                    CarbonImmutable::now(),
                    $journalLines,
                    $invoice->branch_id,
                    $actor,
                );

                try {
                    $invoice->update([
                        'status' => SalesInvoice::STATUS_POSTED,
                        'posted_at' => CarbonImmutable::now(),
                        'idempotency_key' => $idempotencyKey,
                        'request_hash' => $this->requestHash($invoice, $idempotencyKey),
                    ]);
                } catch (QueryException) {
                    // Another invoice already holds this
                    // key — the client reused a key across
                    // two invoices.
                    throw ValidationException::withMessages([
                        'idempotency_key' => trans('sales.post_conflict'),
                    ]);
                }

                AuditLogger::record('sales.invoice_posted', $invoice, [
                    'status' => ['old' => 'draft', 'new' => 'posted'], 'posted_by' => $invoice->posted_by,
                    'document_number' => $invoice->document_number,
                    'total_amount' => $computed['total'],
                    'journal_entry_id' => $journal->getKey(),
                ], $actor, $businessId);

                // F13.3: the stamp duty on the invoice is assessed
                // in the same transaction — a rule in force and a
                // total at or above its minimum create the
                // assessment and its journal; otherwise the
                // invoice posts normally with no assessment.
                app(AssessStampDutyAction::class)(
                    $business,
                    'sales_invoice',
                    (int) $invoice->getKey(),
                    BigDecimal::of($baseTotal),
                    CarbonImmutable::now(),
                    $actor,
                    $invoice->branch_id,
                    null,
                );

                // F15.3 D3: the payable for the consumed
                // stock — a posted consignment purchase
                // invoice (Dr COGS / Cr Payables, no stock
                // movement) in the SAME transaction, so
                // the sale and its payable post together
                // or neither does.
                if ($isConsignment) {
                    /** @var Supplier $consignor */
                    $consignor = $warehouse->supplier;

                    $purchaseInvoice = app(PostConsignmentPurchaseAction::class)(
                        $business,
                        $consignor,
                        $warehouse,
                        $consignmentLines,
                        $actor,
                    );

                    $invoice->update(['consignment_purchase_invoice_id' => (int) $purchaseInvoice->getKey()]);
                }

                return $invoice->fresh();
            });
        });
    }

    private function requestHash(SalesInvoice $invoice, string $idempotencyKey): string
    {
        return hash('sha256', json_encode([
            'invoice_id' => $invoice->getKey(),
            'idempotency_key' => $idempotencyKey,
            'total_amount' => (string) $invoice->total_amount,
            'currency' => $invoice->currency,
        ]));
    }
}
