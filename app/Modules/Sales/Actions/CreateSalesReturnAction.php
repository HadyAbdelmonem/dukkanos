<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Services\ProjectLinkGuard;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesReturnLineBuilder;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a draft sales return (F8.9).
 * Linked to a posted invoice by default;
 * a no-invoice return needs the business
 * setting `sales_return_policy =
 * allow_unlinked` plus a reason (and the
 * `sales.return_unlinked` permission,
 * enforced by the policy). The quantities
 * come from the client; the value, the
 * cost, the tax and the returnable cap
 * come from the server
 * (SalesReturnLineBuilder). A walk-in
 * customer cannot return without an
 * invoice — there is no account to credit
 * and no proof of purchase.
 *
 * @param  array{customer_id: int, project_id?: int|null, warehouse_id: int, quarantine_warehouse_id?: int|null, disposition: string, reason?: string|null, lines: list<array{sales_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>}  $data
 */
final class CreateSalesReturnAction extends Action
{
    public function __construct(
        private readonly SalesReturnLineBuilder $builder,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesInvoice|null $invoice */
        /** @var array{customer_id: int, project_id?: int|null, warehouse_id: int, quarantine_warehouse_id?: int|null, disposition: string, reason?: string|null, lines: list<array{sales_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->find((int) $data['customer_id']);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.customer_foreign'),
            ]);
        }

        $warehouse = Warehouse::query()
            ->where('business_id', $businessId)
            ->find((int) $data['warehouse_id']);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('stock.warehouse_foreign'),
            ]);
        }

        if ($invoice !== null) {
            if ((int) $invoice->business_id !== $businessId || ! $invoice->isPosted()) {
                throw ValidationException::withMessages([
                    'invoice' => trans('sales.return_invoice_not_posted'),
                ]);
            }

            if ((int) $invoice->customer_id !== (int) $customer->getKey()) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.return_customer_mismatch'),
                ]);
            }
        } else {
            $settings = $business->settings;

            if ($settings === null || $settings->sales_return_policy !== BusinessSettings::RETURN_ALLOW_UNLINKED) {
                throw ValidationException::withMessages([
                    'invoice' => trans('sales.return_linked_only'),
                ]);
            }

            if (($data['reason'] ?? null) === null || trim((string) $data['reason']) === '') {
                throw ValidationException::withMessages([
                    'reason' => trans('sales.return_reason_required'),
                ]);
            }

            if ($customer->is_walk_in) {
                throw ValidationException::withMessages([
                    'customer_id' => trans('sales.return_walkin_unlinked_refused'),
                ]);
            }
        }

        // F15.2: a return from an invoice inherits the invoice's
        // project (D3); an explicit project that disagrees is
        // refused, and only an active project accepts new
        // links (D2).
        $projectId = app(ProjectLinkGuard::class)
            ->resolveForLink(
                $business,
                ($data['project_id'] ?? null) !== null ? (int) $data['project_id'] : null,
                $invoice !== null && $invoice->project_id !== null ? (int) $invoice->project_id : null,
            );

        if (! in_array($data['disposition'], SalesReturn::DISPOSITIONS, true)) {
            throw ValidationException::withMessages([
                'disposition' => trans('sales.return_disposition_unknown'),
            ]);
        }

        $quarantine = null;

        if ($data['disposition'] === SalesReturn::DISPOSITION_QUARANTINE) {
            $quarantineId = $data['quarantine_warehouse_id'] ?? null;

            if ($quarantineId === null) {
                throw ValidationException::withMessages([
                    'quarantine_warehouse_id' => trans('sales.return_quarantine_required'),
                ]);
            }

            $quarantine = Warehouse::query()
                ->where('business_id', $businessId)
                ->where('warehouse_type', Warehouse::TYPE_QUARANTINE)
                ->find((int) $quarantineId);

            if ($quarantine === null) {
                throw ValidationException::withMessages([
                    'quarantine_warehouse_id' => trans('sales.return_quarantine_foreign'),
                ]);
            }
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $built = $this->builder->build(
            $business, $invoice, (int) $warehouse->getKey(),
            $data['disposition'], $data['lines'],
        );

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $invoice !== null && $invoice->branch_id !== null ? (int) $invoice->branch_id : null, 'sales_return', 'SRT-', 4,
        );

        return DB::transaction(function () use ($businessId, $invoice, $customer, $projectId, $warehouse, $quarantine, $data, $actor, $built, $documentNumber): SalesReturn {
            $salesReturn = SalesReturn::create([
                'business_id' => $businessId,
                'branch_id' => $invoice !== null ? $invoice->branch_id : null,
                'sales_invoice_id' => $invoice !== null ? $invoice->getKey() : null,
                'customer_id' => $customer->getKey(),
                'project_id' => $projectId,
                'warehouse_id' => $warehouse->getKey(),
                'quarantine_warehouse_id' => $quarantine !== null ? $quarantine->getKey() : null,
                'document_number' => $documentNumber,
                'status' => SalesReturn::STATUS_DRAFT,
                'return_type' => $invoice !== null ? SalesReturn::TYPE_LINKED : SalesReturn::TYPE_NO_INVOICE,
                'disposition' => $data['disposition'],
                'settlement' => SalesReturn::SETTLEMENT_CREDIT,
                'reason' => $data['reason'] ?? null,
                'total_amount' => $built['total'],
                'subtotal_amount' => $built['subtotal'],
                'tax_amount' => $built['tax'],
                'created_by' => $actor->getKey(),
            ]);

            foreach ($built['lines'] as $line) {
                $salesReturn->lines()->create($line);
            }

            AuditLogger::record('sales.return_created', $salesReturn, [
                'document_number' => $documentNumber,
            ], $actor, $businessId);

            return $salesReturn;
        });
    }
}
