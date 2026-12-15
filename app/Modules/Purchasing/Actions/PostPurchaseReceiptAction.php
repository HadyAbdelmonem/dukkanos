<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Services\PurchaseOrderStatusService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a draft receipt (F7.3): one
 * `purchase_receipt` movement per line —
 * that is the stock landing and the
 * weighted-average update (F6.7). The
 * posting runs under the F6.9 deadlock
 * retry (ADR-006 purchase order: the
 * supplier row, then the stock balances
 * ascending). Re-posting refuses (the
 * status guard is the idempotency). No
 * journal is posted here — the GL
 * inventory moves when the invoice posts.
 */
final class PostPurchaseReceiptAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseReceipt $receipt */
        /** @var User $actor */
        [$business, $receipt, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $receipt->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'receipt' => trans('purchasing.receipt_foreign'),
            ]);
        }

        if (! $receipt->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.receipt_not_draft'),
            ]);
        }

        $lines = $receipt->lines()->with('product')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $receipt, $actor, $businessId, $lines): PurchaseReceipt {
            return DB::transaction(function () use ($business, $receipt, $actor, $businessId, $lines): PurchaseReceipt {
                if ($receipt->purchase_order_id !== null) {
                    $order = PurchaseOrder::query()
                        ->where('business_id', $businessId)
                        ->find($receipt->purchase_order_id);

                    if ($order !== null) {
                        $order->supplier()->lockForUpdate()->first();
                    }
                }

                $keys = [];

                foreach ($lines as $line) {
                    $keys[] = [
                        (int) $receipt->warehouse_id,
                        (int) $line->product_id,
                        $line->variant_id !== null ? (int) $line->variant_id : null,
                    ];
                }

                StockBalanceLocker::lockKeys($business, $keys);

                $movementWriter = app(RecordStockMovementAction::class);

                foreach ($lines as $line) {
                    $movementWriter($business, [
                        'warehouse_id' => (int) $receipt->warehouse_id,
                        'product_id' => (int) $line->product_id,
                        'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
                        'source_type' => 'purchase_receipt',
                        'source_id' => (int) $receipt->getKey(),
                        'source_number' => $receipt->document_number,
                        'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                        'unit_quantity' => (string) $line->unit_quantity,
                        'conversion_factor' => (string) $line->conversion_factor_snapshot,
                        'unit_cost' => (string) $line->unit_cost,
                    ], $actor);
                }

                $receipt->update([
                    'status' => PurchaseReceipt::STATUS_POSTED,
                    'received_at' => Carbon::now(),
                ]);

                AuditLogger::record('purchasing.receipt_posted', $receipt, [
                    'status' => ['old' => 'draft', 'new' => 'posted'], 'posted_by' => $receipt->posted_by,
                    'document_number' => $receipt->document_number,
                ], $actor, $businessId);

                if ($receipt->purchase_order_id !== null) {
                    $order = PurchaseOrder::query()
                        ->where('business_id', $businessId)
                        ->find($receipt->purchase_order_id);

                    if ($order !== null) {
                        app(PurchaseOrderStatusService::class)->refresh($order);
                    }
                }

                return $receipt->fresh();
            });
        });
    }
}
