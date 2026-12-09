<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseInvoiceLineResolver;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a purchase order (F7.2). The
 * lines are resolved through the same
 * F7.1 resolver (product / variant / unit
 * snapshot, duplicate-key refusal) — an
 * order line carries no discount, so the
 * resolver's discount defaults to 0.
 *
 * The order is created `approved` when no
 * enabled `purchase_order` rule requires
 * approval, else `pending_approval` (the
 * F6.5 pattern). The threshold applies to
 * the order total (Σ line qty × unit cost).
 *
 * @param  array{supplier_id: int, warehouse_id?: int|null, branch_id?: int|null, notes?: string|null, expected_delivery_date?: string|null, payment_terms?: string|null, currency?: string|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string}>}  $data
 */
final class CreatePurchaseOrderAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{supplier_id: int, warehouse_id?: int|null, branch_id?: int|null, notes?: string|null, expected_delivery_date?: string|null, payment_terms?: string|null, currency?: string|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string}>} $data */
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

        $resolved = $this->resolver->resolve($business, $data['lines']);

        $total = BigDecimal::zero();

        foreach ($resolved as $line) {
            $total = $total->plus(BigDecimal::of($line['unit_quantity'])->multipliedBy(BigDecimal::of($line['unit_cost'])));
        }

        $needsApproval = $this->needsApproval($business, $total);

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $branchId, 'purchase_order', 'PO-', 4,
        );

        $currency = strtoupper((string) ($data['currency'] ?? ''));
        $currency = $currency !== '' ? $currency : strtoupper((string) ($business->base_currency ?: 'EGP'));

        return DB::transaction(function () use ($data, $actor, $businessId, $supplier, $warehouseId, $branchId, $resolved, $documentNumber, $needsApproval, $total, $currency): PurchaseOrder {
            $order = PurchaseOrder::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'supplier_id' => $supplier->getKey(),
                'warehouse_id' => $warehouseId,
                'document_number' => $documentNumber,
                'status' => $needsApproval ? PurchaseOrder::STATUS_PENDING_APPROVAL : PurchaseOrder::STATUS_APPROVED,
                'created_by' => $actor->getKey(),
                'approved_by' => $needsApproval ? null : $actor->getKey(),
                'notes' => $data['notes'] ?? null,
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'currency' => $currency,
            ]);

            foreach ($resolved as $line) {
                $order->lines()->create([
                    'product_id' => $line['product']->getKey(),
                    'variant_id' => $line['variant_id'],
                    'unit_id' => $line['unit_id'],
                    'unit_quantity' => $line['unit_quantity'],
                    'conversion_factor_snapshot' => $line['conversion_factor'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                ]);
            }

            AuditLogger::record('purchasing.order_created', $order, [
                'document_number' => $documentNumber,
                'total_amount' => (string) $total,
            ], $actor, $businessId);

            return $order;
        });
    }

    private function needsApproval(Business $business, BigDecimal $amount): bool
    {
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', ApprovalRule::ACTION_PURCHASE_ORDER)
            ->where('enabled', true)
            ->first();

        if ($rule === null) {
            return false;
        }

        // A null threshold means approval is
        // always required (the F2.9 rule).
        if ($rule->threshold_amount === null) {
            return true;
        }

        return $amount->compareTo(BigDecimal::of($rule->threshold_amount)) >= 0;
    }
}
