<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use App\Modules\Consignment\Models\ConsignmentReturn;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts an unsold return (F15.3 D4): writes one
 * `consignment_return` stock movement per line OUT of the
 * consignment warehouse and reduces the lot's
 * `quantity_remaining`. NO journal — the stock was never
 * in our GL. The returned quantity must not exceed the
 * lot's remaining quantity. A return is posted exactly
 * once.
 */
final class PostConsignmentReturnAction extends Action
{
    protected function handle(mixed ...$args): ConsignmentReturn
    {
        /** @var Business $business */
        /** @var ConsignmentReturn $consignmentReturn */
        /** @var User $actor */
        [$business, $consignmentReturn, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $consignmentReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('consignment.return_foreign'),
            ]);
        }

        if (! $consignmentReturn->isDraft()) {
            throw ValidationException::withMessages([
                'return' => trans('consignment.return_not_draft'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $consignmentReturn, $actor): ConsignmentReturn {
            $movementWriter = app(RecordStockMovementAction::class);

            foreach ($consignmentReturn->lines as $line) {
                $lot = ConsignmentReceiptLine::query()->lockForUpdate()->findOrFail((int) $line->consignment_receipt_line_id);

                $remaining = BigDecimal::of($lot->quantity_remaining);
                $quantity = BigDecimal::of($line->quantity);

                if ($quantity->isGreaterThan($remaining)) {
                    throw ValidationException::withMessages([
                        'lines' => trans('consignment.lot_insufficient'),
                    ]);
                }

                $movementWriter($business, [
                    'warehouse_id' => (int) $consignmentReturn->warehouse_id,
                    'product_id' => (int) $lot->product_id,
                    'variant_id' => $lot->variant_id,
                    'movement_type' => StockMovement::TYPE_CONSIGNMENT_RETURN,
                    'source_type' => 'consignment_return',
                    'source_id' => (int) $consignmentReturn->getKey(),
                    'source_number' => $consignmentReturn->document_number,
                    'unit_id' => $lot->unit_id,
                    'unit_quantity' => (string) $quantity->negated()->toScale(3, RoundingMode::HalfUp),
                    'conversion_factor' => '1.00000000',
                    'unit_cost' => (string) BigDecimal::of($lot->agreed_unit_cost)->toScale(4, RoundingMode::HalfUp),
                ], $actor);

                $lot->update(['quantity_remaining' => (string) $remaining->minus($quantity)->toScale(3, RoundingMode::HalfUp)]);
            }

            $consignmentReturn->update(['status' => ConsignmentReturn::STATUS_POSTED]);

            AuditLogger::record('consignment.return_posted', $consignmentReturn, [
                'document_number' => $consignmentReturn->document_number,
            ], $actor, $businessId);

            return $consignmentReturn->fresh();
        });
    }
}
