<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receives a consignment receipt draft (F15.3 D2): writes
 * one `consignment_receipt` stock movement per line (at the
 * agreed cost, so the warehouse's average_cost tracks the
 * agreed cost) and sets each lot's `quantity_remaining` to
 * its quantity. NO journal is posted — the stock is not
 * ours; the lots are the memo record. A receipt is
 * received exactly once.
 */
final class ReceiveConsignmentReceiptAction extends Action
{
    protected function handle(mixed ...$args): ConsignmentReceipt
    {
        /** @var Business $business */
        /** @var ConsignmentReceipt $receipt */
        /** @var User $actor */
        [$business, $receipt, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $receipt->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'receipt' => trans('consignment.receipt_foreign'),
            ]);
        }

        if (! $receipt->isDraft()) {
            throw ValidationException::withMessages([
                'receipt' => trans('consignment.receipt_not_draft'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $receipt, $actor): ConsignmentReceipt {
            $movementWriter = app(RecordStockMovementAction::class);

            foreach ($receipt->lines as $line) {
                $movementWriter($business, [
                    'warehouse_id' => (int) $receipt->warehouse_id,
                    'product_id' => (int) $line->product_id,
                    'variant_id' => $line->variant_id,
                    'movement_type' => StockMovement::TYPE_CONSIGNMENT_RECEIPT,
                    'source_type' => 'consignment_receipt',
                    'source_id' => (int) $receipt->getKey(),
                    'source_number' => $receipt->document_number,
                    'unit_id' => $line->unit_id,
                    'unit_quantity' => (string) BigDecimal::of($line->quantity)->toScale(3, RoundingMode::HalfUp),
                    'conversion_factor' => '1.00000000',
                    'unit_cost' => (string) BigDecimal::of($line->agreed_unit_cost)->toScale(4, RoundingMode::HalfUp),
                ], $actor);

                $line->update(['quantity_remaining' => (string) BigDecimal::of($line->quantity)->toScale(3, RoundingMode::HalfUp)]);
            }

            $receipt->update(['status' => ConsignmentReceipt::STATUS_RECEIVED]);

            AuditLogger::record('consignment.receipt_received', $receipt, [
                'document_number' => $receipt->document_number,
            ], $actor, $businessId);

            return $receipt->fresh();
        });
    }
}
