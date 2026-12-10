<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\InvoicePaymentSplits;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesCurrencyConverter;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replaces a DRAFT sales invoice's lines
 * (F8.2). The draft is re-priced by the
 * F8.1 engine — a posted invoice is
 * immutable and refuses.
 *
 * @param  array{customer_id?: int|null, warehouse_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, payment_type?: string, paid_amount?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, due_date?: string|null, due_date?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null}>}  $data
 */
final class UpdateSalesInvoiceAction extends Action
{
    public function __construct(
        private readonly SalesInvoiceLineResolver $resolver,
        private readonly SalesPricingService $pricing,
        private readonly PriceApprovalService $priceApprovals,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesInvoice $invoice */
        /** @var array{customer_id?: int|null, warehouse_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, currency?: string|null, exchange_rate?: string|null, payment_type?: string, paid_amount?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, due_date?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null}>} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.invoice_foreign'),
            ]);
        }

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.not_draft'),
            ]);
        }

        $customer = $invoice->customer;

        if (($data['customer_id'] ?? null) !== null) {
            $customer = Customer::query()
                ->where('business_id', $businessId)
                ->find((int) $data['customer_id']);

            if ($customer === null) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.customer_foreign'),
                ]);
            }
        }

        // The payment type: sent wins,
        // otherwise the draft keeps its own.
        // A walk-in customer is cash-only
        // (F5.3) — a credit or partial draft
        // for them is refused before anything
        // is written, whether the customer or
        // the type changed in this update.
        $paymentType = isset($data['payment_type']) && (string) $data['payment_type'] !== ''
            ? (string) $data['payment_type']
            : (string) $invoice->payment_type;

        if (! in_array($paymentType, SalesInvoice::PAYMENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'payment_type' => trans('sales.payment_type_invalid'),
            ]);
        }

        $paidAmount = array_key_exists('paid_amount', $data) && $data['paid_amount'] !== null && (string) $data['paid_amount'] !== ''
            ? (string) $data['paid_amount']
            : (string) $invoice->paid_amount;

        $splitResult = app(InvoicePaymentSplits::class)->normalize(
            $businessId,
            array_key_exists('splits', $data) ? ($data['splits'] ?? null) : $invoice->payment_splits,
            array_key_exists('splits', $data) && ($data['paid_amount'] ?? null) !== null && (string) $data['paid_amount'] !== '' ? (string) $data['paid_amount'] : null,
        );
        $paymentSplits = $splitResult['splits'];

        if ($paymentSplits !== null) {
            $paidAmount = $splitResult['paid'];
            $paymentType = SalesInvoice::PAYMENT_PARTIAL;
        }

        if ($paymentType === SalesInvoice::PAYMENT_PARTIAL && (float) $paidAmount <= 0) {
            throw ValidationException::withMessages([
                'paid_amount' => trans('sales.paid_amount_positive'),
            ]);
        }

        if ($paymentSplits === null && $customer->is_walk_in && $paymentType !== SalesInvoice::PAYMENT_CASH) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.walkin_credit_refused'),
            ]);
        }

        $warehouseId = ($data['warehouse_id'] ?? null) !== null
            ? (int) $data['warehouse_id']
            : ($invoice->warehouse_id !== null ? (int) $invoice->warehouse_id : null);

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $businessId)
                ->find($warehouseId);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('sales.warehouse_foreign'),
                ]);
            }
        }

        $branchId = ($data['branch_id'] ?? null) !== null
            ? (int) $data['branch_id']
            : ($invoice->branch_id !== null ? (int) $invoice->branch_id : null);

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('sales.branch_foreign'),
            ]);
        }

        // The salesperson must be an active
        // member of this business (F2.4). An
        // update that does not send the field
        // keeps the draft's salesperson — the
        // POS never sends it.
        $salespersonId = array_key_exists('salesperson_id', $data)
            ? (($data['salesperson_id'] ?? null) !== null ? (int) $data['salesperson_id'] : null)
            : ($invoice->salesperson_id !== null ? (int) $invoice->salesperson_id : null);

        if (array_key_exists('salesperson_id', $data) && $salespersonId !== null && ! BusinessMember::query()
            ->where('business_id', $businessId)
            ->where('user_id', $salespersonId)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->exists()) {
            throw ValidationException::withMessages([
                'salesperson_id' => trans('sales.salesperson_foreign'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $resolved = $this->resolver->resolve($business, $data['lines'], $warehouseId);

        $pricingLines = array_map(fn (array $line): array => [
            'product_id' => (int) $line['product']->getKey(),
            'variant_id' => $line['variant_id'],
            'unit_id' => (int) $line['unit_id'],
            'unit_quantity' => $line['unit_quantity'],
            'discount_percent' => $line['discount_percent'],
            'discount_type' => $line['discount_type'],
            'discount_amount' => $line['discount_amount'],
            'adjustment_direction' => $line['adjustment_direction'],
            'unit_price_override' => $line['unit_price_override'],
            'is_tax_inclusive' => $line['is_tax_inclusive'],
            'use_last_price' => $line['use_last_price'],
            'cable_roll_id' => $line['cable_roll_id'],
        ], $resolved);

        // An update that sends no discount keeps
        // the draft's stored discount (type +
        // value) — otherwise a customer-only
        // change would silently drop it. The
        // stored amount is in the draft's OLD
        // currency, so it is converted to base
        // via the old stored rate before the
        // engine runs (F14.6); a sent discount
        // is in the (possibly new) invoice
        // currency and is converted via the new
        // rate below. A draft from before the
        // type/value columns keeps its stored
        // computed amount as an amount discount.
        [$invoiceDiscountPercent, $invoiceDiscountAmount] = SalesPricingService::invoiceDiscountParts(
            isset($data['invoice_discount_type']) ? (string) $data['invoice_discount_type'] : null,
            isset($data['invoice_discount_value']) ? (string) $data['invoice_discount_value'] : null,
            isset($data['invoice_discount_percent']) ? (string) $data['invoice_discount_percent'] : null,
            isset($data['invoice_discount_amount']) ? (string) $data['invoice_discount_amount'] : null,
        );

        $discountSent = $invoiceDiscountPercent !== null || $invoiceDiscountAmount !== null;

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? null) === 'addition'
            ? 'addition'
            : (($data['invoice_adjustment_direction'] ?? null) === 'discount'
                ? 'discount'
                : (string) ($invoice->invoice_adjustment_direction ?? 'discount'));

        if ($discountSent) {
            $invoiceDiscountType = $invoiceDiscountPercent !== null ? 'percent' : 'amount';
            $invoiceDiscountValue = $invoiceDiscountPercent ?? $invoiceDiscountAmount;
        } else {
            $invoiceDiscountType = $invoice->invoice_discount_type;
            $invoiceDiscountValue = $invoice->invoice_discount_value !== null ? (string) $invoice->invoice_discount_value : null;

            if ($invoiceDiscountType === null && (float) $invoice->discount_amount !== 0.0) {
                $invoiceDiscountType = 'amount';
                $invoiceDiscountValue = (string) abs((float) $invoice->discount_amount);
            }

            $invoiceDiscountPercent = $invoiceDiscountType === 'percent' ? $invoiceDiscountValue : null;
            $invoiceDiscountAmount = $invoiceDiscountType === 'amount' ? $invoiceDiscountValue : null;
        }

        // F14.6: a draft's currency may change — the rate
        // follows it (an explicit rate wins, else the rate in
        // force today; a foreign currency with no rate in force
        // is refused). A header-only edit that does NOT touch
        // the currency keeps the stored rate.
        $converter = app(SalesCurrencyConverter::class);
        ['currency' => $currency, 'exchange_rate' => $exchangeRate] = $converter->resolveRateForUpdate(
            $business,
            $invoice,
            $data['currency'] ?? null,
            isset($data['exchange_rate']) ? (string) $data['exchange_rate'] : null,
        );

        if ($exchangeRate !== '1.00000000' && $invoiceDiscountAmount !== null) {
            $invoiceDiscountAmount = $discountSent
                ? $converter->toBase($invoiceDiscountAmount, $exchangeRate)
                : $converter->toBase($invoiceDiscountAmount, (string) $invoice->exchange_rate);
        }

        $computed = $this->pricing->compute(
            $business,
            $customer,
            $pricingLines,
            $invoiceDiscountPercent,
            $invoiceDiscountAmount,
            $data['is_tax_inclusive'] ?? (bool) $invoice->is_tax_inclusive,
            CarbonImmutable::today(),
            $actor,
            $warehouseId,
            null,
            null,
            $invoiceAdjustmentDirection,
        );

        if ($exchangeRate !== '1.00000000') {
            $computed = $converter->convertComputed($computed, $exchangeRate);
        }

        // A partial payment must leave an
        // unpaid remainder: paying the full
        // total (or more) is a cash sale, not
        // a partial one. The total is known
        // only after pricing, so the check
        // lives here, not in the request.
        if ($paymentSplits !== null) {
            $paymentType = app(InvoicePaymentSplits::class)->deriveType($paidAmount, (string) $computed['total']);

            if ($customer->is_walk_in && $paymentType !== SalesInvoice::PAYMENT_CASH) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.walkin_credit_refused'),
                ]);
            }
        } elseif ($paymentType === SalesInvoice::PAYMENT_PARTIAL
            && ! BigDecimal::of($paidAmount)->isLessThan(BigDecimal::of($computed['total']))
        ) {
            throw ValidationException::withMessages([
                'paid_amount' => trans('sales.paid_amount_below_total'),
            ]);
        }

        // F8.5: a violation needs a verified
        // manager approval before anything
        // is written.
        $approvalResult = $this->priceApprovals->verifyIfNeeded($business, $actor, $computed['violations'], $data['approval'] ?? null);

        return DB::transaction(function () use ($data, $actor, $business, $businessId, $invoice, $customer, $warehouseId, $branchId, $salespersonId, $computed, $resolved, $approvalResult, $currency, $exchangeRate, $paymentType, $paidAmount, $paymentSplits, $invoiceDiscountType, $invoiceDiscountValue, $invoiceAdjustmentDirection): SalesInvoice {
            $invoice->update([
                'branch_id' => $branchId,
                'customer_id' => $customer->getKey(),
                'warehouse_id' => $warehouseId,
                'payment_type' => $paymentType,
                'paid_amount' => $paymentType === SalesInvoice::PAYMENT_PARTIAL ? $paidAmount : '0.0000',
                'payment_splits' => $paymentSplits,
                'discount_amount' => $computed['invoice_discount_total'],
                'invoice_discount_type' => $invoiceDiscountType,
                'invoice_discount_value' => $invoiceDiscountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'is_tax_inclusive' => (bool) ($data['is_tax_inclusive'] ?? $invoice->is_tax_inclusive),
                'subtotal_amount' => $computed['net_total'],
                'tax_amount' => $computed['tax_total'],
                'total_amount' => $computed['total'],
                'currency' => $currency,
                'exchange_rate' => $exchangeRate,
                'salesperson_id' => $salespersonId,
                'notes' => $data['notes'] ?? $invoice->notes,
                'due_date' => $paymentType === SalesInvoice::PAYMENT_CASH
                    ? null
                    : (array_key_exists('due_date', $data)
                        ? (($data['due_date'] ?? null) !== null && $data['due_date'] !== '' ? (string) $data['due_date'] : null)
                        : $invoice->due_date?->toDateString()),
            ]);

            $invoice->lines()->delete();

            foreach ($computed['lines'] as $index => $line) {
                $invoice->lines()->create([
                    'product_id' => $line['product_id'],
                    'variant_id' => $line['variant_id'],
                    'unit_id' => $line['unit_id'],
                    'cable_roll_id' => $resolved[$index]['cable_roll_id'],
                    'unit_quantity' => $line['unit_quantity'],
                    'conversion_factor_snapshot' => $resolved[$index]['conversion_factor'],
                    'base_quantity' => $resolved[$index]['base_quantity'],
                    'unit_price' => $line['unit_price'],
                    'unit_price_override' => $line['unit_price_override'],
                    'discount_percent' => $line['discount_percent'],
                    'discount_type' => $line['discount_type'],
                    'adjustment_direction' => $line['adjustment_direction'],
                    'discount_amount' => $line['line_discount'],
                    'allocated_discount_amount' => $line['allocated_invoice_discount'],
                    'tax_amount' => $line['tax'],
                    'tax_class' => $line['tax_class'],
                    'line_total' => $line['line_total'],
                    'cost_snapshot' => '0.0000',
                    'is_tax_inclusive' => $line['is_tax_inclusive'],
                    'use_last_price' => $resolved[$index]['use_last_price'],
                ]);
            }

            AuditLogger::record('sales.invoice_updated', $invoice, [
                'document_number' => $invoice->document_number,
                'total_amount' => $computed['total'],
                'salesperson_id' => $salespersonId,
            ], $actor, $businessId);

            if ($approvalResult !== null) {
                $this->priceApprovals->recordApproval($business, $actor, $approvalResult[0], $invoice, $approvalResult[1]);
            }

            return $invoice->fresh();
        });
    }
}
