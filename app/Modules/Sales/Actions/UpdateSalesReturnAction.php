<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesReturnLineBuilder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a DRAFT sales return (F8.9):
 * the disposition / reason / quarantine
 * warehouse and the full line set
 * (replaced wholesale — the F7.1 invoice
 * update rule). The lines are rebuilt by
 * the builder, so the value, the cost,
 * the tax and the returnable cap are
 * recomputed from the server. A posted
 * return cannot be edited.
 *
 * @param  array{disposition?: string, reason?: string|null, quarantine_warehouse_id?: int|null, lines?: list<array{sales_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>}  $data
 */
final class UpdateSalesReturnAction extends Action
{
    public function __construct(
        private readonly SalesReturnLineBuilder $builder,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var array{disposition?: string, reason?: string|null, quarantine_warehouse_id?: int|null, lines?: list<array{sales_invoice_line_id?: int|null, product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>} $data */
        /** @var User $actor */
        [$business, $salesReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $salesReturn->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('sales.return_not_draft'),
            ]);
        }

        $disposition = $data['disposition'] ?? $salesReturn->disposition;

        if (! in_array($disposition, SalesReturn::DISPOSITIONS, true)) {
            throw ValidationException::withMessages([
                'disposition' => trans('sales.return_disposition_unknown'),
            ]);
        }

        $quarantineId = null;

        if ($disposition === SalesReturn::DISPOSITION_QUARANTINE) {
            $quarantineId = $data['quarantine_warehouse_id'] ?? $salesReturn->quarantine_warehouse_id;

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

            $quarantineId = (int) $quarantine->getKey();
        }

        $built = null;

        if (array_key_exists('lines', $data)) {
            if ($data['lines'] === []) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.lines_empty'),
                ]);
            }

            $invoice = $salesReturn->sales_invoice_id !== null
                ? SalesInvoice::query()->where('business_id', $businessId)->find($salesReturn->sales_invoice_id)
                : null;

            $built = $this->builder->build(
                $business, $invoice, (int) $salesReturn->warehouse_id,
                $disposition, $data['lines'],
            );
        }

        return DB::transaction(function () use ($businessId, $salesReturn, $data, $actor, $disposition, $quarantineId, $built): SalesReturn {
            $salesReturn->update([
                'disposition' => $disposition,
                'reason' => $data['reason'] ?? $salesReturn->reason,
                'quarantine_warehouse_id' => $quarantineId,
                'total_amount' => $built !== null ? $built['total'] : $salesReturn->total_amount,
                'subtotal_amount' => $built !== null ? $built['subtotal'] : $salesReturn->subtotal_amount,
                'tax_amount' => $built !== null ? $built['tax'] : $salesReturn->tax_amount,
            ]);

            if ($built !== null) {
                $salesReturn->lines()->delete();

                foreach ($built['lines'] as $line) {
                    $salesReturn->lines()->create($line);
                }
            }

            AuditLogger::record('sales.return_updated', $salesReturn, [
                'document_number' => $salesReturn->document_number,
            ], $actor, $businessId);

            return $salesReturn->fresh();
        });
    }
}
