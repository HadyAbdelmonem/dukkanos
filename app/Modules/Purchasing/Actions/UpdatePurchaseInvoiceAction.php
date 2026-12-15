<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Fx\Support\CurrencyConverter;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Services\PurchaseInvoiceCalculator;
use App\Modules\Purchasing\Services\PurchaseInvoiceLineResolver;
use App\Modules\Sales\Services\InvoicePaymentSplits;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits a DRAFT purchase invoice (F7.1).
 * Lines are replaced wholesale; every amount
 * is recomputed by the calculator. A posted
 * invoice is never edited — correction is a
 * reversal / return (F7.5).
 *
 * @param  array{supplier_id?: int, warehouse_id?: int|null, branch_id?: int|null, currency?: string|null, exchange_rate?: string|null, freight_amount?: string, freight_allocation?: string, discount_amount?: string, discount_type?: string|null, discount_value?: string|null, invoice_adjustment_direction?: string|null, supplier_invoice_number?: string|null, supplier_invoice_date?: string|null, due_date?: string|null, is_tax_inclusive?: bool, notes?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, lines?: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string, discount_amount?: string, discount_type?: string, discount_percent?: string, adjustment_direction?: string|null}>}  $data
 */
final class UpdatePurchaseInvoiceAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
        private readonly PurchaseInvoiceCalculator $calculator,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseInvoice $invoice */
        /** @var array{supplier_id?: int, warehouse_id?: int|null, branch_id?: int|null, currency?: string|null, exchange_rate?: string|null, freight_amount?: string, freight_allocation?: string, discount_amount?: string, discount_type?: string|null, discount_value?: string|null, invoice_adjustment_direction?: string|null, supplier_invoice_number?: string|null, supplier_invoice_date?: string|null, due_date?: string|null, is_tax_inclusive?: bool, notes?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, lines?: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string, discount_amount?: string, discount_type?: string, discount_percent?: string, adjustment_direction?: string|null}>} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('purchasing.invoice_foreign'),
            ]);
        }

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'invoice' => trans('purchasing.not_draft'),
            ]);
        }

        $supplierId = isset($data['supplier_id']) ? (int) $data['supplier_id'] : (int) $invoice->supplier_id;

        $supplier = Supplier::query()
            ->where('business_id', $businessId)
            ->find($supplierId);

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_foreign'),
            ]);
        }

        $supplierInvoiceNumber = array_key_exists('supplier_invoice_number', $data)
            ? trim((string) ($data['supplier_invoice_number'] ?? ''))
            : (string) ($invoice->supplier_invoice_number ?? '');

        if ($supplierInvoiceNumber !== '' && PurchaseInvoice::query()
            ->where('business_id', $businessId)
            ->where('supplier_id', $supplierId)
            ->where('supplier_invoice_number', $supplierInvoiceNumber)
            ->whereKeyNot($invoice->getKey())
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

        $warehouseId = array_key_exists('warehouse_id', $data)
            ? ($data['warehouse_id'] !== null ? (int) $data['warehouse_id'] : null)
            : $invoice->warehouse_id;

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $businessId)
                ->find($warehouseId);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('purchasing.warehouse_foreign'),
                ]);
            }
        }

        $branchId = array_key_exists('branch_id', $data)
            ? ($data['branch_id'] !== null ? (int) $data['branch_id'] : null)
            : $invoice->branch_id;

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('purchasing.branch_foreign'),
            ]);
        }

        $freightAmount = (string) ($data['freight_amount'] ?? $invoice->freight_amount);
        $freightAllocation = (string) ($data['freight_allocation'] ?? $invoice->freight_allocation);
        $discountType = array_key_exists('discount_type', $data)
            ? ($data['discount_type'] !== null ? (string) $data['discount_type'] : null)
            : $invoice->discount_type;
        $discountValue = array_key_exists('discount_value', $data)
            ? ($data['discount_value'] !== null ? (string) $data['discount_value'] : null)
            : ($invoice->discount_value !== null ? (string) $invoice->discount_value : null);
        $invoiceAdjustmentDirection = array_key_exists('invoice_adjustment_direction', $data)
            ? (($data['invoice_adjustment_direction'] ?? 'discount') === 'addition' ? 'addition' : 'discount')
            : (string) ($invoice->invoice_adjustment_direction ?? 'discount');
        $invoiceDiscount = (string) ($data['discount_amount'] ?? $invoice->discount_amount);
        $isTaxInclusive = (bool) ($data['is_tax_inclusive'] ?? $invoice->is_tax_inclusive);

        // F14.2: a draft's currency may change — the rate follows it
        // (an explicit rate wins, else the rate in force today; a
        // foreign currency with no rate in force is refused). A
        // header-only edit that does NOT touch the currency keeps the
        // stored rate — the document retains the rate used (E14.1).
        $currency = array_key_exists('currency', $data) && $data['currency'] !== null
            ? strtoupper((string) $data['currency'])
            : (string) $invoice->currency;

        if (($data['exchange_rate'] ?? null) !== null) {
            $exchangeRate = (string) BigDecimal::of((string) $data['exchange_rate'])->toScale(8, RoundingMode::HalfUp);
        } elseif ($currency !== (string) $invoice->currency) {
            $exchangeRate = (string) app(CurrencyConverter::class)->rateFor($business, $currency, CarbonImmutable::today())->toScale(8, RoundingMode::HalfUp);
        } else {
            $exchangeRate = (string) $invoice->exchange_rate;
        }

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

        // Only an ENTERED amount is unsigned; the
        // stored amount is signed (negative = addition).
        if (($data['discount_amount'] ?? null) !== null && (float) $data['discount_amount'] < 0) {
            throw ValidationException::withMessages([
                'discount_amount' => trans('purchasing.discount_negative'),
            ]);
        }

        // The amounts are ALWAYS recomputed — a
        // header-only edit (freight, discount,
        // tax treatment) changes the totals
        // too. With new lines the input is
        // resolved from the request; otherwise
        // it is rebuilt from the stored lines.
        $rawLines = $data['lines'] ?? null;

        if ($rawLines !== null && $rawLines === []) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        $resolved = $rawLines !== null
            ? $this->resolver->resolve($business, $rawLines)
            : $this->storedLines($business, $invoice);

        $netSum = BigDecimal::zero();

        foreach ($resolved as $line) {
            $netSum = $netSum->plus(
                BigDecimal::of($line['unit_quantity'])
                    ->multipliedBy($line['unit_cost'])
                    ->minus($line['discount_amount'])
            );
        }

        if ($discountType !== null) {
            // Recomputed from the entered choice
            // against the current lines — a
            // percent adjustment follows line edits.
            $invoiceDiscount = $this->calculator->invoiceDiscountAmount($discountType, $discountValue, $netSum, $invoiceAdjustmentDirection);
        } elseif (($data['discount_amount'] ?? null) !== null) {
            $discountType = 'amount';
            $discountValue = $invoiceDiscount;
            $invoiceDiscount = $this->calculator->invoiceDiscountAmount('amount', $invoiceDiscount, $netSum, $invoiceAdjustmentDirection);
        } else {
            // Stored signed amount; an explicit
            // direction change re-signs it, and a
            // discount may still not exceed the
            // (possibly shrunk) lines net.
            $invoiceDiscount = $this->calculator->invoiceDiscountAmount(
                'amount',
                (string) BigDecimal::of($invoiceDiscount)->abs(),
                $netSum,
                $invoiceAdjustmentDirection,
            );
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

        $splitResult = app(InvoicePaymentSplits::class)->normalize(
            $businessId,
            array_key_exists('splits', $data) ? ($data['splits'] ?? null) : $invoice->payment_splits,
            null,
        );
        $paymentSplits = $splitResult['splits'];

        if ($paymentSplits !== null) {
            app(InvoicePaymentSplits::class)->deriveType($splitResult['paid'], (string) $computed['total']);
        }

        return DB::transaction(function () use ($invoice, $data, $actor, $businessId, $supplierId, $supplierInvoiceNumber, $warehouseId, $branchId, $freightAmount, $freightAllocation, $invoiceDiscount, $discountType, $discountValue, $invoiceAdjustmentDirection, $isTaxInclusive, $computed, $paymentSplits, $currency, $exchangeRate): PurchaseInvoice {
            $invoice->update([
                'supplier_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'branch_id' => $branchId,
                'freight_amount' => $freightAmount,
                'freight_allocation' => $freightAllocation,
                'discount_amount' => $invoiceDiscount,
                'discount_type' => $discountType,
                'discount_value' => $discountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'supplier_invoice_number' => $supplierInvoiceNumber !== '' ? $supplierInvoiceNumber : null,
                'supplier_invoice_date' => array_key_exists('supplier_invoice_date', $data)
                    ? $data['supplier_invoice_date']
                    : $invoice->supplier_invoice_date,
                'due_date' => array_key_exists('due_date', $data)
                    ? $data['due_date']
                    : $invoice->due_date,
                'is_tax_inclusive' => $isTaxInclusive,
                'total_amount' => $computed['total'],
                'currency' => $currency,
                'exchange_rate' => $exchangeRate,
                'notes' => $data['notes'] ?? $invoice->notes,
                'payment_splits' => $paymentSplits,
            ]);

            $invoice->lines()->delete();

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

            AuditLogger::record('purchasing.invoice_updated', $invoice, [
                'document_number' => $invoice->document_number,
                'total_amount' => $invoice->total_amount,
            ], $actor, $businessId);

            return $invoice->fresh();
        });
    }

    /**
     * Rebuilds the calculator's input from the
     * invoice's stored lines (header-only
     * edits): the product is re-resolved, the
     * stored unit snapshot is reused as-is.
     *
     * @return list<array{product: Product, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor: string, base_quantity: string, unit_cost: string, discount_amount: string, discount_type: string, discount_percent: string, adjustment_direction: string}>
     */
    private function storedLines(Business $business, PurchaseInvoice $invoice): array
    {
        $resolved = [];

        foreach ($invoice->lines()->with('product')->get() as $stored) {
            $resolved[] = [
                'product' => $stored->product,
                'variant_id' => $stored->variant_id,
                'unit_id' => $stored->unit_id,
                'unit_quantity' => (string) $stored->unit_quantity,
                'conversion_factor' => (string) $stored->conversion_factor_snapshot,
                'base_quantity' => (string) $stored->base_quantity,
                'unit_cost' => (string) $stored->unit_cost,
                'discount_amount' => (string) $stored->discount_amount,
                'discount_type' => (string) $stored->discount_type,
                'discount_percent' => (string) $stored->discount_percent,
                'adjustment_direction' => (string) ($stored->adjustment_direction ?? 'discount'),
            ];
        }

        return $resolved;
    }
}
