<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Services\PurchaseReturnLineBuilder;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a draft purchase return (F7.5).
 * Linked to a posted invoice by default;
 * a no-invoice return needs the business
 * setting `return_policy = allow_unlinked`
 * plus a reason. The quantities come from
 * the client; the cost, the tax and the
 * returnable cap come from the server
 * (PurchaseReturnLineBuilder). A blocked
 * supplier may still receive a return —
 * it reduces what is owed, it does not
 * order more.
 *
 * @param  array{supplier_id: int, warehouse_id: int, quarantine_warehouse_id?: int|null, disposition: string, reason?: string|null, lines: list<array{purchase_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>}  $data
 */
final class CreatePurchaseReturnAction extends Action
{
    public function __construct(
        private readonly PurchaseReturnLineBuilder $builder,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseInvoice|null $invoice */
        /** @var array{supplier_id: int, warehouse_id: int, quarantine_warehouse_id?: int|null, disposition: string, reason?: string|null, lines: list<array{purchase_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $supplier = Supplier::query()
            ->where('business_id', $businessId)
            ->find((int) $data['supplier_id']);

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_foreign'),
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
                    'invoice' => trans('purchasing.return_invoice_not_posted'),
                ]);
            }

            if ((int) $invoice->supplier_id !== (int) $supplier->getKey()) {
                throw ValidationException::withMessages([
                    'supplier_id' => trans('purchasing.return_supplier_mismatch'),
                ]);
            }
        } else {
            $settings = $business->settings;

            if ($settings === null || $settings->return_policy !== BusinessSettings::RETURN_ALLOW_UNLINKED) {
                throw ValidationException::withMessages([
                    'invoice' => trans('purchasing.return_linked_only'),
                ]);
            }

            if (($data['reason'] ?? null) === null || trim((string) $data['reason']) === '') {
                throw ValidationException::withMessages([
                    'reason' => trans('purchasing.return_reason_required'),
                ]);
            }
        }

        if (! in_array($data['disposition'], PurchaseReturn::DISPOSITIONS, true)) {
            throw ValidationException::withMessages([
                'disposition' => trans('purchasing.return_disposition_unknown'),
            ]);
        }

        $quarantine = null;

        if ($data['disposition'] === PurchaseReturn::DISPOSITION_QUARANTINE) {
            $quarantineId = $data['quarantine_warehouse_id'] ?? null;

            if ($quarantineId === null) {
                throw ValidationException::withMessages([
                    'quarantine_warehouse_id' => trans('purchasing.return_quarantine_required'),
                ]);
            }

            $quarantine = Warehouse::query()
                ->where('business_id', $businessId)
                ->where('warehouse_type', Warehouse::TYPE_QUARANTINE)
                ->find((int) $quarantineId);

            if ($quarantine === null) {
                throw ValidationException::withMessages([
                    'quarantine_warehouse_id' => trans('purchasing.return_quarantine_foreign'),
                ]);
            }
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        $built = $this->builder->build($business, $invoice, (int) $warehouse->getKey(), $data['lines']);

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $invoice !== null && $invoice->branch_id !== null ? (int) $invoice->branch_id : null, 'purchase_return', 'PRT-', 4,
        );

        return DB::transaction(function () use ($businessId, $invoice, $supplier, $warehouse, $quarantine, $data, $actor, $built, $documentNumber): PurchaseReturn {
            $purchaseReturn = PurchaseReturn::create([
                'business_id' => $businessId,
                'purchase_invoice_id' => $invoice !== null ? $invoice->getKey() : null,
                'supplier_id' => $supplier->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'quarantine_warehouse_id' => $quarantine !== null ? $quarantine->getKey() : null,
                'document_number' => $documentNumber,
                'status' => PurchaseReturn::STATUS_DRAFT,
                'return_type' => $invoice !== null ? PurchaseReturn::TYPE_LINKED : PurchaseReturn::TYPE_NO_INVOICE,
                'disposition' => $data['disposition'],
                'reason' => $data['reason'] ?? null,
                'total_amount' => $built['total'],
                'created_by' => $actor->getKey(),
            ]);

            foreach ($built['lines'] as $line) {
                $purchaseReturn->lines()->create($line);
            }

            AuditLogger::record('purchasing.return_created', $purchaseReturn, [
                'document_number' => $documentNumber,
            ], $actor, $businessId);

            return $purchaseReturn;
        });
    }
}
