<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\ApprovalService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Services\ProjectLinkGuard;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a DRAFT quotation (F8.7). The
 * document number comes from the F1.5
 * sequence (`QTN-0001`…); every amount is
 * computed by the F8.1 engine — the client
 * never supplies a price or a total. A
 * quotation is FOR a named customer (no
 * walk-in default — an offer needs someone
 * to send it to) and carries a validity
 * date. The floor and discount-limit rules
 * apply (a quote below the floor is a
 * promise the shop cannot keep); the
 * below-cost check is skipped (no
 * warehouse is named — nothing is issued).
 * A violation needs a verified manager
 * approval before anything is written,
 * recorded against the quotation.
 *
 * @param  array{customer_id: int, project_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, valid_until: string, payment_terms?: string|null, delivery_terms?: string|null, payment_terms?: string|null, delivery_terms?: string|null, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>}  $data
 */
final class CreateQuotationAction extends Action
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
        /** @var array{customer_id: int, project_id?: int|null, branch_id?: int|null, salesperson_id?: int|null, valid_until: string, invoice_discount_type?: string|null, invoice_discount_value?: string|null, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, invoice_adjustment_direction?: string|null, payment_terms?: string|null, delivery_terms?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, discount_type?: string|null, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive?: bool|null}>} $data */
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

        // F15.2: an optional project link, guarded (D2) — only
        // an active project of this business accepts new links.
        $projectId = app(ProjectLinkGuard::class)
            ->resolveForLink($business, ($data['project_id'] ?? null) !== null ? (int) $data['project_id'] : null);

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

        $invoiceAdjustmentDirection = ($data['invoice_adjustment_direction'] ?? 'discount') === 'addition'
            ? 'addition'
            : 'discount';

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
            $data['is_tax_inclusive'] ?? null,
            CarbonImmutable::today(),
            $actor,
            null,
            null,
            null,
            $invoiceAdjustmentDirection,
        );

        // F8.7 decision 10: the floor and
        // discount-limit rules apply to a
        // quote; a violation needs a verified
        // manager approval before anything
        // is written.
        $approvalResult = $this->priceApprovals->verifyIfNeeded($business, $actor, $computed['violations'], $data['approval'] ?? null);

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $branchId, 'quotation', 'QTN-', 4,
        );

        $currency = $business->settings !== null && $business->settings->currency !== ''
            ? $business->settings->currency
            : 'EGP';

        return DB::transaction(function () use ($data, $actor, $business, $businessId, $customer, $projectId, $branchId, $salespersonId, $computed, $resolved, $invoiceDiscountType, $invoiceDiscountValue, $documentNumber, $currency, $approvalResult, $invoiceAdjustmentDirection): Quotation {
            $quotation = Quotation::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'customer_id' => $customer->getKey(),
                'project_id' => $projectId,
                'document_number' => $documentNumber,
                'status' => Quotation::STATUS_DRAFT,
                'version' => 1,
                'valid_until' => $data['valid_until'],
                'discount_amount' => $computed['invoice_discount_total'],
                'invoice_discount_type' => $invoiceDiscountType,
                'invoice_discount_value' => $invoiceDiscountValue,
                'invoice_adjustment_direction' => $invoiceAdjustmentDirection,
                'is_tax_inclusive' => (bool) ($data['is_tax_inclusive'] ?? $business->settings->tax_inclusive ?? false),
                'subtotal_amount' => $computed['net_total'],
                'tax_amount' => $computed['tax_total'],
                'total_amount' => $computed['total'],
                'currency' => $currency,
                'exchange_rate' => '1.000000',
                'created_by' => $actor->getKey(),
                'salesperson_id' => $salespersonId,
                'payment_terms' => $data['payment_terms'] ?? null,
                'delivery_terms' => $data['delivery_terms'] ?? null,
                'notes' => $data['notes'] ?? null,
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

            AuditLogger::record('sales.quotation_created', $quotation, [
                'document_number' => $documentNumber,
                'total_amount' => $computed['total'],
                'salesperson_id' => $salespersonId,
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

            return $quotation;
        });
    }
}
