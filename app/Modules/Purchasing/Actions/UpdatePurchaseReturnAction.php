<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Services\PurchaseReturnLineBuilder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a DRAFT purchase return (F7.5):
 * the disposition / reason / quarantine
 * warehouse and the full line set
 * (replaced wholesale — the F7.1 invoice
 * update rule). The lines are rebuilt by
 * the builder, so the cost, the tax and
 * the returnable cap are recomputed from
 * the server. A posted return cannot be
 * edited.
 *
 * @param  array{disposition?: string, reason?: string|null, quarantine_warehouse_id?: int|null, lines?: list<array{purchase_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>}  $data
 */
final class UpdatePurchaseReturnAction extends Action
{
    public function __construct(
        private readonly PurchaseReturnLineBuilder $builder,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseReturn $purchaseReturn */
        /** @var array{disposition?: string, reason?: string|null, quarantine_warehouse_id?: int|null, lines?: list<array{purchase_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>} $data */
        /** @var User $actor */
        [$business, $purchaseReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $purchaseReturn->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.return_not_draft'),
            ]);
        }

        $disposition = $data['disposition'] ?? $purchaseReturn->disposition;

        if (! in_array($disposition, PurchaseReturn::DISPOSITIONS, true)) {
            throw ValidationException::withMessages([
                'disposition' => trans('purchasing.return_disposition_unknown'),
            ]);
        }

        $quarantineId = null;

        if ($disposition === PurchaseReturn::DISPOSITION_QUARANTINE) {
            $quarantineId = $data['quarantine_warehouse_id'] ?? $purchaseReturn->quarantine_warehouse_id;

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

            $quarantineId = (int) $quarantine->getKey();
        }

        $built = null;

        if (array_key_exists('lines', $data)) {
            if ($data['lines'] === []) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.lines_empty'),
                ]);
            }

            $invoice = $purchaseReturn->purchase_invoice_id !== null
                ? PurchaseInvoice::query()->where('business_id', $businessId)->find($purchaseReturn->purchase_invoice_id)
                : null;

            $built = $this->builder->build($business, $invoice, (int) $purchaseReturn->warehouse_id, $data['lines']);
        }

        return DB::transaction(function () use ($purchaseReturn, $data, $actor, $businessId, $disposition, $quarantineId, $built): PurchaseReturn {
            $purchaseReturn->update([
                'disposition' => $disposition,
                'reason' => array_key_exists('reason', $data) ? $data['reason'] : $purchaseReturn->reason,
                'quarantine_warehouse_id' => $quarantineId,
                'total_amount' => $built !== null ? $built['total'] : $purchaseReturn->total_amount,
            ]);

            if ($built !== null) {
                $purchaseReturn->lines()->delete();

                foreach ($built['lines'] as $line) {
                    $purchaseReturn->lines()->create($line);
                }
            }

            AuditLogger::record('purchasing.return_updated', $purchaseReturn, [
                'document_number' => $purchaseReturn->document_number,
            ], $actor, $businessId);

            return $purchaseReturn->fresh();
        });
    }
}
