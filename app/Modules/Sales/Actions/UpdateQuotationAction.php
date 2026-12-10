<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a quotation (F8.7). A DRAFT is
 * edited freely (no revision — it is
 * un-sent). Editing a SENT quotation
 * snapshots the state it replaces into
 * quotation_revisions, bumps the version,
 * and returns the status to draft (a
 * revised quotation must be re-sent).
 * ACCEPTED / EXPIRED / REJECTED
 * quotations are closed and cannot be
 * edited. The floor and discount-limit
 * rules apply the same way as at creation
 * (F8.7 decision 10).
 *
 * @param  array{customer_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, valid_until?: string|null, payment_terms?: string|null, delivery_terms?: string|null, payment_terms?: string|null, delivery_terms?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>}  $data
 */
final class UpdateQuotationAction extends Action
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
        /** @var Quotation $quotation */
        /** @var array{customer_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, valid_until?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, payment_terms?: string|null, delivery_terms?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>} $data */
        /** @var User $actor */
        [$business, $quotation, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $quotation->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_foreign'),
            ]);
        }

        if (! $quotation->isDraft() && ! $quotation->isSent()) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_not_editable'),
            ]);
        }

        $customer = $quotation->customer;

        if (($data['customer_id'] ?? null) !== null) {
            /** @var Customer|null $found */
            $found = Customer::query()
                ->where('business_id', $businessId)
                ->find((int) $data['customer_id']);

            if ($found === null) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.customer_foreign'),
                ]);
            }

            $customer = $found;
        }

        $branchId = ($data['branch_id'] ?? null) !== null
            ? (int) $data['branch_id']
            : $quotation->branch_id;

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('sales.branch_foreign'),
            ]);
        }

        $salespersonId = ($data['salesperson_id'] ?? null) !== null
            ? (int) $data['salesperson_id']
            : $quotation->salesperson_id;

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

        [$invoiceDiscountPercent, $invoiceDiscountAmount] = SalesPricingService::invoiceDiscountParts(
            isset($data['invoice_discount_type']) ? (string) $data['invoice_discount_type'] : null,
            isset($data['invoice_discount_value']) ? (string) $data['invoice_discount_value'] : null,
            isset($data['invoice_discount_percent']) ? (string) $data['invoice_discount_percent'] : null,
            isset($data['invoice_discount_amount']) ? (string) $data['invoice_discount_amount'] : null,
        );

        // The entered type/value are stored so an edit re-opens
        // with the same % / amount choice (legacy percent/amount
        // payloads are normalised into the same shape).
        $invoiceDiscountType = $invoiceDiscountPercent !== null
            ? 'percent'
            : ($invoiceDiscountAmount !== null ? 'amount' : null);
        $invoiceDiscountValue = $invoiceDiscountPercent ?? $invoiceDiscountAmount;

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? null) === 'addition'
            ? 'addition'
            : (($data['invoice_adjustment_direction'] ?? null) === 'discount'
                ? 'discount'
                : (string) ($quotation->invoice_adjustment_direction ?? 'discount'));

        // Percent caps mirror the line ones: a discount percent
        // caps at 100, an addition percent at 1000.
        if ($invoiceDiscountPercent !== null
            && ((float) $invoiceDiscountPercent < 0 || (float) $invoiceDiscountPercent > ($invoiceAdjustmentDirection === 'addition' ? 1000 : 100))) {
            throw ValidationException::withMessages([
                'invoice_discount_value' => trans('sales.discount_percent_range'),
            ]);
        }

        $computed = $this->pricing->compute(
            $business,
            $customer,
            $pricingLines,
            $invoiceDiscountPercent,
            $invoiceDiscountAmount,
            $data['is_tax_inclusive'] ?? (bool) $quotation->is_tax_inclusive,
            CarbonImmutable::today(),
            $actor,
            null,
            null,
            null,
            $invoiceAdjustmentDirection,
        );

        $approvalResult = $this->priceApprovals->verifyIfNeeded($business, $actor, $computed['violations'], $data['approval'] ?? null);

        return DB::transaction(function () use ($business, $businessId, $quotation, $data, $actor, $customer, $branchId, $salespersonId, $computed, $resolved, $invoiceDiscountType, $invoiceDiscountValue, $approvalResult, $invoiceAdjustmentDirection): Quotation {
            $wasSent = $quotation->isSent();

            if ($wasSent) {
                // Snapshot the version being
                // replaced, then bump it and
                // return the quotation to draft.
                $quotation->revisions()->create([
                    'version' => (int) $quotation->version,
                    'snapshot' => $this->snapshot($quotation),
                    'created_by' => $actor->getKey(),
                ]);
            }

            $quotation->lines()->delete();

            $quotation->update([
                'customer_id' => $customer->getKey(),
                'branch_id' => $branchId,
                'salesperson_id' => $salespersonId,
                'status' => Quotation::STATUS_DRAFT,
                'version' => (int) $quotation->version + ($wasSent ? 1 : 0),
                'valid_until' => $data['valid_until'] ?? $quotation->valid_until,
                'discount_amount' => $computed['invoice_discount_total'],
                'invoice_discount_type' => $invoiceDiscountType,
                'invoice_discount_value' => $invoiceDiscountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'is_tax_inclusive' => (bool) ($data['is_tax_inclusive'] ?? $quotation->is_tax_inclusive),
                'subtotal_amount' => $computed['net_total'],
                'tax_amount' => $computed['tax_total'],
                'total_amount' => $computed['total'],
                'payment_terms' => $data['payment_terms'] ?? $quotation->payment_terms,
                'delivery_terms' => $data['delivery_terms'] ?? $quotation->delivery_terms,
                'notes' => $data['notes'] ?? $quotation->notes,
            ]);

            foreach ($computed['lines'] as $index => $line) {
                $quotation->lines()->create([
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

            AuditLogger::record('sales.quotation_updated', $quotation, [
                'document_number' => $quotation->document_number,
                'total_amount' => $computed['total'],
                'version' => (int) $quotation->version,
                'revised' => $wasSent,
            ], $actor, $businessId);

            if ($approvalResult !== null) {
                $this->approvals->recordOverride(
                    $business,
                    $actor,
                    $approvalResult[0],
                    $quotation,
                    PriceApprovalService::ACTION_PRICE_OVERRIDE,
                    (string) $quotation->total_amount,
                    $approvalResult[1],
                    'sales.approve_price',
                );
            }

            return $quotation->fresh();
        });
    }

    /**
     * The snapshot of the quotation being
     * replaced: its amounts, validity and
     * notes, plus one row per line with the
     * product name as it read at the time.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Quotation $quotation): array
    {
        $quotation->loadMissing(['lines.product:id,name_ar', 'lines.variant:id,name', 'lines.unit:id,name_ar']);

        return [
            'version' => (int) $quotation->version,
            'valid_until' => $quotation->valid_until !== null ? $quotation->valid_until->toDateString() : null,
            'discount_amount' => (string) $quotation->discount_amount,
            'invoice_adjustment_direction' => (string) ($quotation->invoice_adjustment_direction ?? 'discount'),
            'is_tax_inclusive' => (bool) $quotation->is_tax_inclusive,
            'subtotal_amount' => (string) $quotation->subtotal_amount,
            'tax_amount' => (string) $quotation->tax_amount,
            'total_amount' => (string) $quotation->total_amount,
            'notes' => $quotation->notes,
            'lines' => $quotation->lines->map(fn ($line): array => [
                'product_id' => (int) $line->product_id,
                'product_name' => $line->product !== null ? (string) $line->product->name_ar : '',
                'variant_name' => $line->variant !== null ? (string) $line->variant->name : null,
                'unit_name' => $line->unit !== null ? (string) $line->unit->name_ar : null,
                'unit_quantity' => (string) $line->unit_quantity,
                'unit_price' => (string) $line->unit_price,
                'unit_price_override' => $line->unit_price_override !== null ? (string) $line->unit_price_override : null,
                'discount_percent' => (string) $line->discount_percent,
                'discount_type' => (string) $line->discount_type,
                'discount_amount' => (string) $line->discount_amount,
                'adjustment_direction' => (string) ($line->adjustment_direction ?? 'discount'),
                'tax_amount' => (string) $line->tax_amount,
                'line_total' => (string) $line->line_total,
            ])->all(),
        ];
    }
}
