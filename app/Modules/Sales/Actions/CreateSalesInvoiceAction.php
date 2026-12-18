<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Services\ProjectLinkGuard;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\InvoicePaymentSplits;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesCurrencyConverter;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a DRAFT sales invoice (F8.2) — a
 * POS cart. The document number comes from
 * the F1.5 sequence (`INV-0001`…); every
 * amount on the draft is computed by the
 * F8.1 engine — the client never supplies
 * a price or a total. A draft with no
 * customer uses the walk-in customer.
 *
 * @param  array{customer_id?: int|null, project_id?: int|null, warehouse_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, sales_order_id?: int|null, idempotency_key?: string|null, currency?: string|null, exchange_rate?: string|null, payment_type?: string, paid_amount?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, due_date?: string|null, due_date?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null}>}  $data
 */
final class CreateSalesInvoiceAction extends Action
{
    public function __construct(
        private readonly SalesInvoiceLineResolver $resolver,
        private readonly SalesPricingService $pricing,
        private readonly PriceApprovalService $priceApprovals,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{customer_id?: int|null, project_id?: int|null, warehouse_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, sales_order_id?: int|null, idempotency_key?: string|null, currency?: string|null, exchange_rate?: string|null, payment_type?: string, paid_amount?: string|null, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, due_date?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null}>} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $customer = null;

        if (($data['customer_id'] ?? null) !== null) {
            $customer = Customer::query()
                ->where('business_id', $businessId)
                ->find((int) $data['customer_id']);

            if ($customer === null) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.customer_foreign'),
                ]);
            }
        } else {
            $customer = app(EnsureWalkInCustomerAction::class)($business);
        }

        // The payment type: cash pays in full
        // at checkout, credit pays nothing
        // now, partial pays `paid_amount` now.
        // The walk-in is cash-only (F5.3): a
        // credit or partial sale to them is
        // refused here, before anything is
        // written — a partial always leaves an
        // unpaid remainder.
        $paymentType = isset($data['payment_type']) && (string) $data['payment_type'] !== '' ? (string) $data['payment_type'] : 'cash';

        if (! in_array($paymentType, SalesInvoice::PAYMENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'payment_type' => trans('sales.payment_type_invalid'),
            ]);
        }

        $paidAmount = ($data['paid_amount'] ?? null) !== null && (string) $data['paid_amount'] !== ''
            ? (string) $data['paid_amount']
            : '0';

        // Split payments entered on the form:
        // their sum IS the paid amount and the
        // type derives from it once priced.
        $splitResult = app(InvoicePaymentSplits::class)->normalize(
            $businessId,
            $data['splits'] ?? null,
            ($data['paid_amount'] ?? null) !== null && (string) $data['paid_amount'] !== '' ? (string) $data['paid_amount'] : null,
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

        // F15.2: an invoice from an order inherits the order's
        // project (D3); an explicit project that disagrees is
        // refused, and only an active project accepts new
        // links (D2).
        $inheritedProjectId = null;

        if (($data['sales_order_id'] ?? null) !== null) {
            $order = SalesOrder::query()
                ->where('business_id', $businessId)
                ->find((int) $data['sales_order_id']);

            if ($order === null) {
                throw ValidationException::withMessages([
                    'sales_order_id' => trans('sales.order_foreign'),
                ]);
            }

            $inheritedProjectId = $order->project_id !== null ? (int) $order->project_id : null;
        }

        $projectId = app(ProjectLinkGuard::class)
            ->resolveForLink($business, ($data['project_id'] ?? null) !== null ? (int) $data['project_id'] : null, $inheritedProjectId);

        $warehouseId = ($data['warehouse_id'] ?? null) !== null ? (int) $data['warehouse_id'] : null;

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

        $branchId = ($data['branch_id'] ?? null) !== null ? (int) $data['branch_id'] : null;

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('sales.branch_foreign'),
            ]);
        }

        // The salesperson must be an active
        // member of this business (F2.4) — a
        // user from another business, or an
        // invited/suspended one, is refused.
        $salespersonId = ($data['salesperson_id'] ?? null) !== null ? (int) $data['salesperson_id'] : null;

        if ($salespersonId !== null && ! BusinessMember::query()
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

        // F14.6: the draft's currency is chosen at creation (the
        // base currency by default). The price list is base, so
        // the incoming invoice discount — entered in the invoice
        // currency — is converted to base before the engine runs,
        // and the computed amounts are converted back to the
        // invoice currency after. A foreign currency with no rate
        // in force is refused — never a silent 1. The rate is
        // frozen on the draft.
        $converter = app(SalesCurrencyConverter::class);
        ['currency' => $currency, 'exchange_rate' => $exchangeRate] = $converter->resolveRate(
            $business,
            $data['currency'] ?? null,
            isset($data['exchange_rate']) ? (string) $data['exchange_rate'] : null,
        );

        [$invoiceDiscountPercent, $invoiceDiscountAmount] = SalesPricingService::invoiceDiscountParts(
            isset($data['invoice_discount_type']) ? (string) $data['invoice_discount_type'] : null,
            isset($data['invoice_discount_value']) ? (string) $data['invoice_discount_value'] : null,
            isset($data['invoice_discount_percent']) ? (string) $data['invoice_discount_percent'] : null,
            isset($data['invoice_discount_amount']) ? (string) $data['invoice_discount_amount'] : null,
        );

        // The stored discount type/value are
        // the entered ones (in the invoice
        // currency); the engine runs in base,
        // so an amount discount is converted
        // for the computation only.
        $invoiceDiscountType = $invoiceDiscountPercent !== null
            ? 'percent'
            : ($invoiceDiscountAmount !== null ? 'amount' : null);
        $invoiceDiscountValue = $invoiceDiscountPercent ?? $invoiceDiscountAmount;

        if ($invoiceDiscountAmount !== null && $exchangeRate !== '1.00000000') {
            $invoiceDiscountAmount = $converter->toBase($invoiceDiscountAmount, $exchangeRate);
        }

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

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? 'discount') === 'addition'
            ? 'addition'
            : 'discount';

        $computed = $this->pricing->compute(
            $business,
            $customer,
            $pricingLines,
            $invoiceDiscountPercent,
            $invoiceDiscountAmount,
            $data['is_tax_inclusive'] ?? null,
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

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $branchId, 'sales_invoice', 'INV-', 4,
        );

        return DB::transaction(function () use ($data, $actor, $business, $businessId, $customer, $projectId, $warehouseId, $branchId, $salespersonId, $computed, $resolved, $documentNumber, $currency, $exchangeRate, $approvalResult, $paymentType, $paidAmount, $paymentSplits, $invoiceDiscountType, $invoiceDiscountValue, $invoiceAdjustmentDirection): SalesInvoice {
            // Due date (18 Dec 2026): measured against the branch's today,
        // never UTC's, and never allowed to precede the document date.
        $documentDate = \Carbon\CarbonImmutable::now(\App\Shared\Dates\BusinessTime::timezone())->startOfDay();
        $enteredDueDate = trim((string) ($data['due_date'] ?? ''));
        $dueDate = $paymentType === SalesInvoice::PAYMENT_CASH || $enteredDueDate === '' ? null : $enteredDueDate;

        if ($dueDate !== null && $dueDate < $documentDate->toDateString()) {
            throw ValidationException::withMessages([
                'due_date' => trans('sales.due_date_before_document'),
            ]);
        }

        $invoice = SalesInvoice::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'customer_id' => $customer->getKey(),
                'project_id' => $projectId,
                'warehouse_id' => $warehouseId,
                'document_number' => $documentNumber,
                'status' => SalesInvoice::STATUS_DRAFT,
                'payment_type' => $paymentType,
                'paid_amount' => $paymentType === SalesInvoice::PAYMENT_PARTIAL ? $paidAmount : '0.0000',
                'payment_splits' => $paymentSplits,
                'discount_amount' => $computed['invoice_discount_total'],
                'invoice_discount_type' => $invoiceDiscountType,
                'invoice_discount_value' => $invoiceDiscountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                // An omitted flag follows the business VAT default instead of
                // hard false, so the stored flag can never disagree with the
                // amounts the pricing service computed from that same default.
                'is_tax_inclusive' => (bool) ($data['is_tax_inclusive'] ?? $business->settings->tax_inclusive ?? false),
                'subtotal_amount' => $computed['net_total'],
                'tax_amount' => $computed['tax_total'],
                'total_amount' => $computed['total'],
                'currency' => $currency,
                'exchange_rate' => $exchangeRate,
                'idempotency_key' => ($data['idempotency_key'] ?? null) !== null && $data['idempotency_key'] !== '' ? (string) $data['idempotency_key'] : null,
                'request_hash' => null,
                'created_by' => $actor->getKey(),
                'salesperson_id' => $salespersonId,
                'sales_order_id' => ($data['sales_order_id'] ?? null) !== null ? (int) $data['sales_order_id'] : null,
                'posted_at' => null,
                'notes' => $data['notes'] ?? null,
                // Explicit due date only matters with an unpaid
                // remainder; a cash invoice owes nothing.
                'due_date' => $paymentType === SalesInvoice::PAYMENT_CASH ? null : $dueDate,
            ]);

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

            AuditLogger::record('sales.invoice_created', $invoice, [
                'document_number' => $documentNumber,
                'total_amount' => $computed['total'],
                'salesperson_id' => $salespersonId,
            ], $actor, $businessId);

            if ($approvalResult !== null) {
                $this->priceApprovals->recordApproval($business, $actor, $approvalResult[0], $invoice, $approvalResult[1]);
            }

            return $invoice;
        });
    }
}
