<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Services\ProjectLinkGuard;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a DRAFT sales order (F8.8). The
 * document number comes from the F1.5
 * sequence (`SO-0001`…); every amount is
 * computed by the F8.1 engine — the client
 * never supplies a price or a total. An order
 * is FOR a named customer (no walk-in — an
 * advance is a liability owed to someone).
 * The floor and discount-limit rules apply
 * (an order below the floor is a promise the
 * shop cannot keep); the below-cost check is
 * skipped (no stock is issued at order time —
 * the warehouse, when named, only holds a
 * reservation at confirmation). A violation
 * needs a verified manager approval before
 * anything is written, recorded against the
 * order.
 *
 * @param  array{customer_id: int, project_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, warehouse_id?: int|null, quotation_id?: int|null, delivery_date?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>}  $data
 */
final class CreateSalesOrderAction extends Action
{
    public function __construct(
        private readonly SalesInvoiceLineResolver $resolver,
        private readonly SalesPricingService $pricing,
        private readonly PriceApprovalService $priceApprovals,
        private readonly ApprovalService $approvals,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{customer_id: int, project_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, warehouse_id?: int|null, quotation_id?: int|null, delivery_date?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        /** @var Customer|null $customer */
        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->find((int) $data['customer_id']);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.customer_foreign'),
            ]);
        }

        if ($customer->is_walk_in) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.walkin_order_refused'),
            ]);
        }

        // F15.2: an order from a quotation inherits the
        // quotation's project (D3); an explicit project that
        // disagrees is refused, and only an active project
        // accepts new links (D2).
        $inheritedProjectId = null;

        if (($data['quotation_id'] ?? null) !== null) {
            $quotation = Quotation::query()
                ->where('business_id', $businessId)
                ->find((int) $data['quotation_id']);

            if ($quotation === null) {
                throw ValidationException::withMessages([
                    'quotation_id' => trans('sales.quotation_foreign'),
                ]);
            }

            $inheritedProjectId = $quotation->project_id !== null ? (int) $quotation->project_id : null;
        }

        $projectId = app(ProjectLinkGuard::class)
            ->resolveForLink($business, ($data['project_id'] ?? null) !== null ? (int) $data['project_id'] : null, $inheritedProjectId);

        $branchId = ($data['branch_id'] ?? null) !== null ? (int) $data['branch_id'] : null;

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('sales.branch_foreign'),
            ]);
        }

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

        $warehouseId = ($data['warehouse_id'] ?? null) !== null ? (int) $data['warehouse_id'] : null;

        if ($warehouseId !== null && ! Warehouse::query()->where('business_id', $businessId)->whereKey($warehouseId)->exists()) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('sales.warehouse_foreign'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $resolved = $this->resolver->resolve($business, $data['lines']);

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

        [$orderDiscountPercent, $orderDiscountAmount] = SalesPricingService::invoiceDiscountParts(
            isset($data['invoice_discount_type']) ? (string) $data['invoice_discount_type'] : null,
            isset($data['invoice_discount_value']) ? (string) $data['invoice_discount_value'] : null,
            isset($data['invoice_discount_percent']) ? (string) $data['invoice_discount_percent'] : null,
            isset($data['invoice_discount_amount']) ? (string) $data['invoice_discount_amount'] : null,
        );
        $orderDiscountType = $orderDiscountPercent !== null ? 'percent' : ($orderDiscountAmount !== null ? 'amount' : null);
        $orderDiscountValue = $orderDiscountPercent ?? $orderDiscountAmount;

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? 'discount') === 'addition'
            ? 'addition'
            : 'discount';

        // Percent caps mirror the line ones: a discount percent
        // caps at 100, an addition percent at 1000.
        if ($orderDiscountPercent !== null
            && ((float) $orderDiscountPercent < 0 || (float) $orderDiscountPercent > ($invoiceAdjustmentDirection === 'addition' ? 1000 : 100))) {
            throw ValidationException::withMessages([
                'invoice_discount_value' => trans('sales.discount_percent_range'),
            ]);
        }

        $computed = $this->pricing->compute(
            $business,
            $customer,
            $pricingLines,
            $orderDiscountPercent,
            $orderDiscountAmount,
            $data['is_tax_inclusive'] ?? null,
            CarbonImmutable::today(),
            $actor,
            null,
            null,
            null,
            $invoiceAdjustmentDirection,
        );

        $approvalResult = $this->priceApprovals->verifyIfNeeded($business, $actor, $computed['violations'], $data['approval'] ?? null);

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $branchId, 'sales_order', 'SO-', 4,
        );

        $currency = $business->settings !== null && $business->settings->currency !== ''
            ? $business->settings->currency
            : 'EGP';

        return DB::transaction(function () use ($data, $actor, $business, $businessId, $customer, $projectId, $branchId, $salespersonId, $warehouseId, $computed, $resolved, $orderDiscountType, $orderDiscountValue, $documentNumber, $currency, $approvalResult, $invoiceAdjustmentDirection): SalesOrder {
            $order = SalesOrder::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'customer_id' => $customer->getKey(),
                'project_id' => $projectId,
                'document_number' => $documentNumber,
                'status' => SalesOrder::STATUS_DRAFT,
                'quotation_id' => ($data['quotation_id'] ?? null) !== null ? (int) $data['quotation_id'] : null,
                'warehouse_id' => $warehouseId,
                'discount_amount' => $computed['invoice_discount_total'],
                'delivery_date' => ($data['delivery_date'] ?? null) !== null && $data['delivery_date'] !== '' ? (string) $data['delivery_date'] : null,
                'invoice_discount_type' => $orderDiscountType,
                'invoice_discount_value' => $orderDiscountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'is_tax_inclusive' => (bool) ($data['is_tax_inclusive'] ?? $business->settings->tax_inclusive ?? false),
                'subtotal_amount' => $computed['net_total'],
                'tax_amount' => $computed['tax_total'],
                'total_amount' => $computed['total'],
                'currency' => $currency,
                'exchange_rate' => '1.000000',
                'created_by' => $actor->getKey(),
                'salesperson_id' => $salespersonId,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($computed['lines'] as $index => $line) {
                $order->lines()->create([
                    'product_id' => $line['product_id'],
                    'variant_id' => $line['variant_id'],
                    'unit_id' => $line['unit_id'],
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
                    'line_total' => $line['line_total'],
                    'is_tax_inclusive' => $line['is_tax_inclusive'],
                ]);
            }

            AuditLogger::record('sales.order_created', $order, [
                'document_number' => $documentNumber,
                'total_amount' => $computed['total'],
                'salesperson_id' => $salespersonId,
            ], $actor, $businessId);

            if ($approvalResult !== null) {
                $this->approvals->recordOverride(
                    $business,
                    $actor,
                    $approvalResult[0],
                    $order,
                    PriceApprovalService::ACTION_PRICE_OVERRIDE,
                    (string) $order->total_amount,
                    $approvalResult[1],
                    'sales.approve_price',
                );
            }

            return $order;
        });
    }
}
