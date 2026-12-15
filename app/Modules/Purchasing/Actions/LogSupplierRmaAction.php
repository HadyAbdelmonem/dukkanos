<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Models\SupplierRmaLine;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Log a draft RMA (F7.7): draft → logged.
 * The defective goods move from the
 * sellable warehouse to the quarantine
 * warehouse (`transfer_out` +
 * `transfer_in`, the F6.5/F6.12 direct
 * movement pattern). No journal — the
 * inventory value is unchanged, only
 * the location. The RMA requires a
 * `TYPE_QUARANTINE` warehouse in the
 * business.
 *
 * The warranty check: logging refuses
 * when the warranty has expired, unless
 * the staff explicitly marks the RMA
 * out-of-warranty (with a reason) —
 * which is recorded in the audit.
 *
 * @param  array{out_of_warranty?: bool, out_of_warranty_reason?: string|null}  $data
 */
final class LogSupplierRmaAction extends Action
{
    protected function handle(mixed ...$args): SupplierRma
    {
        /** @var Business $business */
        /** @var SupplierRma $rma */
        /** @var array $data */
        /** @var User $actor */
        [$business, $rma, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $rma->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.rma_not_draft'),
            ]);
        }

        if ($rma->warranty_until !== null
            && $rma->warranty_until->toDateString() < CarbonImmutable::today()->toDateString()
            && ($data['out_of_warranty'] ?? false) !== true
        ) {
            throw ValidationException::withMessages([
                'warranty_until' => trans('purchasing.rma_warranty_expired'),
            ]);
        }

        if (($data['out_of_warranty'] ?? false) === true && empty($data['out_of_warranty_reason'])) {
            throw ValidationException::withMessages([
                'out_of_warranty_reason' => trans('purchasing.rma_out_of_warranty_reason_required'),
            ]);
        }

        $quarantine = Warehouse::query()
            ->where('business_id', $businessId)
            ->where('warehouse_type', Warehouse::TYPE_QUARANTINE)
            ->orderBy('id')
            ->first();

        if ($quarantine === null) {
            throw ValidationException::withMessages([
                'quarantine_warehouse_id' => trans('purchasing.rma_quarantine_required'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $rma, $data, $actor, $businessId, $quarantine): SupplierRma {
            return DB::transaction(function () use ($business, $rma, $data, $actor, $businessId, $quarantine): SupplierRma {
                StockBalanceLocker::lockKeys($business, $rma->lines->map(fn ($line) => [
                    (int) $rma->warehouse_id,
                    (int) $line->product_id,
                    $line->variant_id !== null ? (int) $line->variant_id : null,
                ])->all());

                foreach ($rma->lines as $line) {
                    $this->move($business, $rma, $line, $actor, $rma->warehouse_id, StockMovement::TYPE_TRANSFER_OUT, '-'.(string) $line->base_quantity);
                    $this->move($business, $rma, $line, $actor, $quarantine->getKey(), StockMovement::TYPE_TRANSFER_IN, (string) $line->base_quantity);
                }

                $rma->update([
                    'status' => SupplierRma::STATUS_LOGGED,
                    'quarantine_warehouse_id' => $quarantine->getKey(),
                    'out_of_warranty' => ($data['out_of_warranty'] ?? false) === true,
                    'out_of_warranty_reason' => $data['out_of_warranty_reason'] ?? null,
                    'logged_at' => CarbonImmutable::now(),
                ]);

                AuditLogger::record('purchasing.rma_logged', $rma, [
                    'document_number' => $rma->document_number,
                    'quarantine_warehouse_id' => $quarantine->getKey(),
                ], $actor, $businessId);

                return $rma->fresh();
            });
        });
    }

    private function move(Business $business, SupplierRma $rma, SupplierRmaLine $line, User $actor, int $warehouseId, string $type, string $signedBaseQuantity): void
    {
        app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => $warehouseId,
            'product_id' => $line->product_id,
            'variant_id' => $line->variant_id,
            'movement_type' => $type,
            'source_type' => 'supplier_rma',
            'source_id' => $rma->getKey(),
            'source_number' => $rma->document_number,
            'unit_id' => $line->unit_id,
            'unit_quantity' => $signedBaseQuantity,
            'conversion_factor' => (string) $line->conversion_factor_snapshot,
            'unit_cost' => (string) $line->cost_snapshot,
        ], $actor);
    }
}
