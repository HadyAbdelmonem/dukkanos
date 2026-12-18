<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Modules\Purchasing\Services\PurchaseInvoiceLineResolver;
use App\Modules\Sales\Services\InvoicePaymentSplits;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use App\Shared\Dates\BusinessTime;
use Illuminate\Validation\ValidationException;

/**
 * Creates a DRAFT purchase invoice (F7.1).
 * The document number comes from the F1.5
 * sequence (`PI-0001`…); every amount on
 * the draft is computed by the calculator —
 * the client never supplies a total.
 *
 * @param  array{supplier_id: int, warehouse_id?: int|null, branch_id?: int|null, currency?: string, exchange_rate?: string, freight_amount?: string, freight_allocation?: string, discount_amount?: string, discount_type?: string|null, discount_value?: string|null, invoice_adjustment_direction?: string|null, supplier_invoice_number?: string|null, supplier_invoice_date?: string|null, due_date?: string|null, is_tax_inclusive?: bool, notes?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string, discount_amount?: string, discount_type?: string, discount_percent?: string, adjustment_direction?: string|null}>}  $data
 */
final class CreatePurchaseInvoiceAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
        private readonly PurchaseInvoiceCalculator $calculator,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{supplier_id: int, warehouse_id?: int|null, branch_id?: int|null, purchase_order_id?: int|null, currency?: string, exchange_rate?: string, freight_amount?: string, freight_allocation?: string, discount_amount?: string, discount_type?: string|null, discount_value?: string|null, invoice_adjustment_direction?: string|null, supplier_invoice_number?: string|null, supplier_invoice_date?: string|null, due_date?: string|null, is_tax_inclusive?: bool, notes?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string, discount_amount?: string, discount_type?: string, discount_percent?: string, adjustment_direction?: string|null}>} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $supplier = Supplier::query()
            ->where('business_id', $businessId)
            ->find((int) $data['supplier_id']);

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_foreign'),
            ]);
        }

        // Due date (18 Dec 2026): the document date is the branch's
        // today, never UTC's, and a due date can never land before it.
        $documentDate = CarbonImmutable::now(BusinessTime::timezone())->startOfDay();
        $enteredDueDate = trim((string) ($data['due_date'] ?? ''));
        $dueDate = $enteredDueDate !== ''
            ? $enteredDueDate
            : ($supplier->payment_terms_days > 0
                ? $documentDate->addDays((int) $supplier->payment_terms_days)->toDateString()
                : null);

        if ($dueDate !== null && $dueDate < $documentDate->toDateString()) {
            throw ValidationException::withMessages([
                'due_date' => trans('purchasing.due_date_before_document'),
            ]);
        }

        // Duplicate-entry prevention: one supplier bill number
        // per supplier (ERPNext/Odoo matching rule).
        $supplierInvoiceNumber = trim((string) ($data['supplier_invoice_number'] ?? ''));

        if ($supplierInvoiceNumber !== '' && PurchaseInvoice::query()
            ->where('business_id', $businessId)
            ->where('supplier_id', $supplier->getKey())
            ->where('supplier_invoice_number', $supplierInvoiceNumber)
            ->exists()
        ) {
            throw ValidationException::withMessages([
                'supplier_invoice_number' => trans('purchasing.supplier_invoice_duplicate'),
            ]);
        }

        if ($supplier->isBlocked()) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_blocked'),
            ]);
        }

        $warehouseId = ($data['warehouse_id'] ?? null) !== null ? (int) $data['warehouse_id'] : null;

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $businessId)
                ->find($warehouseId);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('purchasing.warehouse_foreign'),
                ]);
            }

            // F15.3 D8: ordinary purchase receipts never go
            // into a consignment warehouse — that stock is
            // the consignor's and arrives through a
            // consignment receipt.
            if ($warehouse->isConsignment()) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('purchasing.warehouse_consignment'),
                ]);
            }
        }

        $branchId = ($data['branch_id'] ?? null) !== null ? (int) $data['branch_id'] : null;

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('purchasing.branch_foreign'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        $freightAmount = (string) ($data['freight_amount'] ?? '0');
        $freightAllocation = (string) ($data['freight_allocation'] ?? PurchaseInvoice::FREIGHT_BY_VALUE);
        $discountType = ($data['discount_type'] ?? null) !== null ? (string) $data['discount_type'] : null;
        $discountValue = ($data['discount_value'] ?? null) !== null ? (string) $data['discount_value'] : null;
        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? 'discount') === 'addition'
            ? 'addition'
            : 'discount';
        $invoiceDiscount = (string) ($data['discount_amount'] ?? '0');
        // An omitted flag follows the business VAT default, so the stored
        // flag can never disagree with the amounts pricing computed from it.
        $isTaxInclusive = (bool) ($data['is_tax_inclusive'] ?? $business->settings->tax_inclusive ?? false);

        if ((float) $freightAmount < 0) {
            throw ValidationException::withMessages([
                'freight_amount' => trans('purchasing.freight_negative'),
            ]);
        }

        if (! in_array($freightAllocation, PurchaseInvoice::FREIGHT_ALLOCATIONS, true)) {
            throw ValidationException::withMessages([
                'freight_allocation' => trans('purchasing.freight_allocation_unknown'),
            ]);
        }

        if ((float) $invoiceDiscount < 0) {
            throw ValidationException::withMessages([
                'discount_amount' => trans('purchasing.discount_negative'),
            ]);
        }

        // F7.2: a linked order must belong to
        // this business.
        if (($data['purchase_order_id'] ?? null) !== null) {
            $linkedOrder = PurchaseOrder::query()
                ->where('business_id', $businessId)
                ->find((int) $data['purchase_order_id']);

            if ($linkedOrder === null) {
                throw ValidationException::withMessages([
                    'purchase_order_id' => trans('purchasing.order_foreign'),
                ]);
            }
        }

        $resolved = $this->resolver->resolve($business, $data['lines']);

        $netSum = BigDecimal::zero();

        foreach ($resolved as $line) {
            $netSum = $netSum->plus(
                BigDecimal::of($line['unit_quantity'])
                    ->multipliedBy($line['unit_cost'])
                    ->minus($line['discount_amount'])
            );
        }

        if ($discountType !== null) {
            $invoiceDiscount = $this->calculator->invoiceDiscountAmount($discountType, $discountValue, $netSum, $invoiceAdjustmentDirection);
        } elseif (($data['discount_amount'] ?? null) !== null) {
            $discountType = 'amount';
            $discountValue = $invoiceDiscount;
            // Legacy amount path: signed by direction,
            // same caps as the typed path.
            $invoiceDiscount = $this->calculator->invoiceDiscountAmount('amount', $invoiceDiscount, $netSum, $invoiceAdjustmentDirection);
        } elseif ($invoiceAdjustmentDirection === 'addition') {
            $invoiceDiscount = $this->calculator->invoiceDiscountAmount('amount', $invoiceDiscount, $netSum, $invoiceAdjustmentDirection);
        }

        $computed = $this->calculator->compute(
            $business,
            $resolved,
            $freightAmount,
            $freightAllocation,
            $invoiceDiscount,
            $isTaxInclusive,
            CarbonImmutable::today(),
        );

        $splitResult = app(InvoicePaymentSplits::class)->normalize($businessId, $data['splits'] ?? null, null);
        $paymentSplits = $splitResult['splits'];

        if ($paymentSplits !== null) {
            app(InvoicePaymentSplits::class)->deriveType($splitResult['paid'], (string) $computed['total']);
        }

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $branchId, 'purchase_invoice', 'PI-', 4,
        );

        // F14.2: the invoice currency is chosen at creation (the base
        // currency by default). Line costs are in the invoice currency.
        // The rate is the explicit one when supplied, else the rate in
        // force today; a foreign currency with no rate in force is
        // refused — never a silent 1. The rate is frozen on the draft
        // and kept at posting (E14.1).
        $currency = strtoupper((string) ($data['currency'] ?? ''));
        $baseCurrency = strtoupper($business->settings !== null && $business->settings->currency !== ''
            ? $business->settings->currency
            : 'EGP');

        if ($currency === '') {
            $currency = $baseCurrency;
        }

        $exchangeRate = ($data['exchange_rate'] ?? null) !== null
            ? (string) BigDecimal::of((string) $data['exchange_rate'])->toScale(8, RoundingMode::HalfUp)
            : (string) app(CurrencyConverter::class)->rateFor($business, $currency, CarbonImmutable::today())->toScale(8, RoundingMode::HalfUp);

        return DB::transaction(function () use ($data, $actor, $businessId, $supplier, $supplierInvoiceNumber, $warehouseId, $branchId, $freightAmount, $freightAllocation, $invoiceDiscount, $discountType, $discountValue, $invoiceAdjustmentDirection, $isTaxInclusive, $computed, $documentNumber, $paymentSplits, $currency, $exchangeRate): PurchaseInvoice {
            $invoice = PurchaseInvoice::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'supplier_id' => $supplier->getKey(),
                'warehouse_id' => $warehouseId,
                'purchase_order_id' => ($data['purchase_order_id'] ?? null) !== null ? (int) $data['purchase_order_id'] : null,
                'document_number' => $documentNumber,
                'status' => PurchaseInvoice::STATUS_DRAFT,
                'freight_amount' => $freightAmount,
                'freight_allocation' => $freightAllocation,
                'discount_amount' => $invoiceDiscount,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'supplier_invoice_number' => $supplierInvoiceNumber !== '' ? $supplierInvoiceNumber : null,
                'supplier_invoice_date' => $data['supplier_invoice_date'] ?? null,
                // Due date defaults from the supplier's payment
                // terms when not entered (Odoo/ERPNext behaviour).
                'due_date' => $dueDate,

                'is_tax_inclusive' => $isTaxInclusive,
                'total_amount' => $computed['total'],
                'currency' => $currency,
                'exchange_rate' => $exchangeRate,
                'idempotency_key' => null,
                'request_hash' => null,
                'created_by' => $actor->getKey(),
                'posted_at' => null,
                'notes' => $data['notes'] ?? null,
                'payment_splits' => $paymentSplits,
            ]);

            foreach ($computed['lines'] as $line) {
                $invoice->lines()->create([
                    'product_id' => $line['product']->getKey(),
                    'variant_id' => $line['variant_id'],
                    'unit_id' => $line['unit_id'],
                    'unit_quantity' => $line['unit_quantity'],
                    'conversion_factor_snapshot' => $line['conversion_factor'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'discount_amount' => $line['discount_amount'],
                    'discount_type' => $line['discount_type'],
                    'discount_percent' => $line['discount_percent'],
                    'adjustment_direction' => $line['adjustment_direction'],
                    'allocated_discount_amount' => $line['allocated_discount_amount'],
                    'allocated_freight_amount' => $line['allocated_freight_amount'],
                    'tax_amount' => $line['tax_amount'],
                    'tax_class' => $line['tax_class'],
                    'line_total' => $line['line_total'],
                    'cost_snapshot' => $line['cost_snapshot'],
                ]);
            }

            AuditLogger::record('purchasing.invoice_created', $invoice, [
                'document_number' => $documentNumber,
                'total_amount' => $computed['total'],
            ], $actor, $businessId);

            return $invoice;
        });
    }
}
