<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Modules\Purchasing\Services\PurchaseOrderStatusService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a DRAFT purchase invoice (F7.1).
 * In ONE transaction (wrapped in the F6.9
 * deadlock retry, balance keys locked first
 * in ascending order) it:
 *
 * 1. recomputes every amount from the stored
 *    lines (the posted values win over the
 *    draft's — a tax rate may have changed);
 * 2. creates the `purchase_receipts` row and
 *    one `purchase_receipt` stock movement
 *    per line (the movement's unit_cost is
 *    the landed cost per BASE unit, so the
 *    F6.7 weighted average includes the
 *    freight from day one);
 * 3. posts ONE balanced journal: Dr inventory
 *    (goods + freight) + Dr VAT input / Cr
 *    payables (the invoice total);
 * 4. marks the invoice posted with its
 *    idempotency key + request hash.
 *
 * Idempotency (E7.9): posting the same
 * invoice with the same key + hash returns
 * the posted invoice; a different payload
 * refuses with 409. A mid-post failure
 * rolls the whole transaction back — no
 * receipt, no movement, no journal, the
 * invoice stays a draft.
 */
final class PostPurchaseInvoiceAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceCalculator $calculator,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseInvoice $invoice */
        /** @var string $idempotencyKey */
        /** @var User $actor */
        [$business, $invoice, $idempotencyKey, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('purchasing.invoice_foreign'),
            ]);
        }

        if ($invoice->isPosted()) {
            if ($invoice->idempotency_key === $idempotencyKey
                && $invoice->request_hash === $this->requestHash($invoice, $idempotencyKey)
            ) {
                return $invoice;
            }

            throw ValidationException::withMessages([
                'idempotency_key' => trans('purchasing.post_conflict'),
            ]);
        }

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'invoice' => trans('purchasing.not_draft'),
            ]);
        }

        if ($invoice->warehouse_id === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('purchasing.warehouse_required'),
            ]);
        }

        if ($invoice->supplier->isBlocked()) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_blocked'),
            ]);
        }

        $lines = $invoice->lines()->with('product')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $invoice, $idempotencyKey, $actor, $businessId, $lines): PurchaseInvoice {
            return DB::transaction(function () use ($business, $invoice, $idempotencyKey, $actor, $businessId, $lines): PurchaseInvoice {
                // ADR-006 purchase order: (1) the
                // document number was allocated at
                // creation; (2) the supplier row;
                // (3) the stock balances, ascending;
                // (4) the journal insert.
                $invoice->supplier()->lockForUpdate()->first();

                $keys = [];

                foreach ($lines as $line) {
                    $keys[] = [
                        (int) $invoice->warehouse_id,
                        (int) $line->product_id,
                        $line->variant_id !== null ? (int) $line->variant_id : null,
                    ];
                }

                StockBalanceLocker::lockKeys($business, $keys);

                $resolved = [];

                foreach ($lines as $line) {
                    $resolved[] = [
                        'product' => $line->product,
                        'variant_id' => $line->variant_id,
                        'unit_id' => $line->unit_id,
                        'unit_quantity' => (string) $line->unit_quantity,
                        'conversion_factor' => (string) $line->conversion_factor_snapshot,
                        'base_quantity' => (string) $line->base_quantity,
                        'unit_cost' => (string) $line->unit_cost,
                        // Signed: negative = addition (زيادة).
                        'discount_amount' => (string) $line->discount_amount,
                        'discount_type' => (string) $line->discount_type,
                        'discount_percent' => (string) $line->discount_percent,
                        'adjustment_direction' => (string) ($line->adjustment_direction ?? 'discount'),
                    ];
                }

                $computed = $this->calculator->compute(
                    $business,
                    $resolved,
                    (string) $invoice->freight_amount,
                    $invoice->freight_allocation,
                    (string) $invoice->discount_amount,
                    (bool) $invoice->is_tax_inclusive,
                    CarbonImmutable::today(),
                );

                // خ7: zero/negative purchase totals never post.
                if (! BigDecimal::of((string) $computed['total'])->isPositive()) {
                    throw ValidationException::withMessages([
                        'total' => trans('purchasing.total_not_positive'),
                    ]);
                }

                $inventoryAccount = AccountMappingResolver::accountFor($business, 'inventory');
                $vatAccount = AccountMappingResolver::accountFor($business, 'vat_input');
                $payablesAccount = AccountMappingResolver::accountFor($business, 'payables');

                foreach (['inventory' => $inventoryAccount, 'vat_input' => $vatAccount, 'payables' => $payablesAccount] as $role => $account) {
                    if ($account === null) {
                        throw ValidationException::withMessages([
                            'invoice' => trans('purchasing.post_unmapped_role', ['role' => $role]),
                        ]);
                    }
                }

                // The recomputed values replace the
                // draft's (a tax rate may have changed
                // since the draft was written).
                foreach ($computed['lines'] as $index => $computedLine) {
                    $lines[$index]->update([
                        'allocated_discount_amount' => $computedLine['allocated_discount_amount'],
                        'allocated_freight_amount' => $computedLine['allocated_freight_amount'],
                        'tax_amount' => $computedLine['tax_amount'],
                        'line_total' => $computedLine['line_total'],
                        'cost_snapshot' => $computedLine['cost_snapshot'],
                    ]);
                }

                $invoice->update([
                    'total_amount' => $computed['total'],
                ]);

                // F7.3: the movements cover only the
                // UNRECEIVED portion of each line —
                // goods already received via a
                // standalone receipt must not land
                // twice. The auto-receipt's lines
                // record exactly what this posting
                // received, so the order's received
                // derivation counts it. The
                // subtraction is the received-but-
                // not-yet-invoiced quantity — an
                // auto-receipt's quantities are
                // already invoiced by their own
                // invoice and must not be subtracted
                // again.
                $receivedByKey = [];

                if ($invoice->purchase_order_id !== null) {
                    $receiptOrder = PurchaseOrder::query()
                        ->where('business_id', $businessId)
                        ->find($invoice->purchase_order_id);

                    if ($receiptOrder !== null) {
                        $receivedByKey = app(PurchaseOrderStatusService::class)->unInvoicedReceivedByKey($receiptOrder);
                    }
                }

                $receipt = PurchaseReceipt::create([
                    'business_id' => $businessId,
                    'purchase_invoice_id' => $invoice->getKey(),
                    'purchase_order_id' => $invoice->purchase_order_id,
                    'warehouse_id' => $invoice->warehouse_id,
                    'document_number' => $invoice->document_number,
                    'status' => PurchaseReceipt::STATUS_POSTED,
                    'received_at' => CarbonImmutable::now(),
                    'created_by' => $actor->getKey(),
                ]);

                $movementWriter = app(RecordStockMovementAction::class);

                foreach ($computed['lines'] as $computedLine) {
                    $key = $computedLine['product']->getKey().':'.($computedLine['variant_id'] ?? 0);
                    $alreadyReceived = $receivedByKey[$key] ?? BigDecimal::zero();
                    $portionBase = BigDecimal::of($computedLine['base_quantity'])->minus($alreadyReceived);

                    if (! $portionBase->isPositive()) {
                        continue;
                    }

                    // The full line is unreceived: the
                    // movement keeps the line's unit
                    // (the F7.1 shape). A partial
                    // portion is written in the BASE
                    // unit — exact, no precision dust.
                    if ($portionBase->compareTo(BigDecimal::of($computedLine['base_quantity'])) === 0) {
                        $movementUnitId = $computedLine['unit_id'];
                        $movementUnitQuantity = $computedLine['unit_quantity'];
                        $movementFactor = $computedLine['conversion_factor'];
                    } else {
                        $baseUnit = ProductUnit::query()
                            ->where('product_id', $computedLine['product']->getKey())
                            ->where('unit_role', ProductUnit::ROLE_BASE)
                            ->first();

                        $movementUnitId = $baseUnit !== null ? (int) $baseUnit->unit_id : null;
                        $movementUnitQuantity = $portionBase->toScale(3)->__toString();
                        $movementFactor = '1.00000000';
                    }

                    // F14.4: the movement's unit_cost is the
                    // per-base-unit cost in the BASE currency —
                    // the cost_snapshot is in the invoice
                    // currency, so it is converted at the
                    // invoice's stored rate. CostingService
                    // builds the moving average from this
                    // value, so a foreign receipt enters the
                    // average in pounds, like the inventory GL.
                    $baseUnitCost = (string) BigDecimal::of($computedLine['cost_snapshot'])
                        ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate))
                        ->toScale(4, RoundingMode::HalfUp);

                    $movementWriter($business, [
                        'warehouse_id' => (int) $invoice->warehouse_id,
                        'product_id' => (int) $computedLine['product']->getKey(),
                        'variant_id' => $computedLine['variant_id'],
                        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
                        'source_type' => 'purchase_invoice',
                        'source_id' => (int) $invoice->getKey(),
                        'source_number' => $invoice->document_number,
                        'unit_id' => $movementUnitId,
                        'unit_quantity' => $movementUnitQuantity,
                        'conversion_factor' => $movementFactor,
                        'unit_cost' => $baseUnitCost,
                    ], $actor);

                    $receipt->lines()->create([
                        'product_id' => (int) $computedLine['product']->getKey(),
                        'variant_id' => $computedLine['variant_id'],
                        'unit_id' => $movementUnitId,
                        'unit_quantity' => $movementUnitQuantity,
                        'conversion_factor_snapshot' => $movementFactor,
                        'base_quantity' => $portionBase->toScale(3)->__toString(),
                        'unit_cost' => $computedLine['cost_snapshot'],
                    ]);
                }

                $journalLines = [
                    [
                        'gl_account_id' => (int) $inventoryAccount->getKey(),
                        'debit' => $computed['inventory_value'],
                        'credit' => '0.0000',
                    ],
                ];

                if (BigDecimal::of($computed['tax_total'])->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $vatAccount->getKey(),
                        'debit' => $computed['tax_total'],
                        'credit' => '0.0000',
                    ];
                }

                $journalLines[] = [
                    'gl_account_id' => (int) $payablesAccount->getKey(),
                    'debit' => '0.0000',
                    'credit' => $computed['total'],
                ];

                /** @var JournalEntry $journal */
                $journal = app(PostingService::class)->post(
                    $business,
                    'purchase_invoice',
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
                        'status' => PurchaseInvoice::STATUS_POSTED,
                        'posted_at' => CarbonImmutable::now(),
                        'idempotency_key' => $idempotencyKey,
                        'request_hash' => $this->requestHash($invoice, $idempotencyKey),
                    ]);
                } catch (QueryException) {
                    // Another invoice already holds this
                    // key — the client reused a key across
                    // two invoices.
                    throw ValidationException::withMessages([
                        'idempotency_key' => trans('purchasing.post_conflict'),
                    ]);
                }

                AuditLogger::record('purchasing.invoice_posted', $invoice, [
                    'status' => ['old' => 'draft', 'new' => 'posted'], 'posted_by' => $invoice->posted_by,
                    'document_number' => $invoice->document_number,
                    'total_amount' => $computed['total'],
                    'receipt_id' => $receipt->getKey(),
                    'journal_entry_id' => $journal->getKey(),
                ], $actor, $businessId);

                // F7.2: a posted invoice is the
                // receipt — the linked order's
                // received status follows from it.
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

    private function requestHash(PurchaseInvoice $invoice, string $idempotencyKey): string
    {
        return hash('sha256', json_encode([
            'invoice_id' => $invoice->getKey(),
            'idempotency_key' => $idempotencyKey,
            'total_amount' => (string) $invoice->total_amount,
            'currency' => $invoice->currency,
        ]));
    }
}
