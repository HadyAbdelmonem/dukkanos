<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\StockTransferAvailability;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a stock transfer (F6.5). The
 * record is created first (status
 * `pending_approval` when the F2.9
 * approval rule for action `stock_transfer`
 * requires it, else `approved`); the
 * movements are posted by
 * DispatchStockTransferAction, never here.
 *
 * The approval threshold applies to the
 * transfer's absolute VALUE — the sum over
 * lines of quantity × the source balance's
 * average cost.
 *
 * @param  array{from_warehouse_id: int, to_warehouse_id: int, quarantine_warehouse_id?: int|null, in_transit?: bool, lines: list<array{product_id: int, variant_id?: int|null, quantity: string}>, notes?: string|null}  $data
 */
final class CreateStockTransferAction extends Action
{
    protected function handle(mixed ...$args): StockTransfer
    {
        /** @var Business $business */
        /** @var array{from_warehouse_id: int, to_warehouse_id: int, quarantine_warehouse_id?: int|null, in_transit?: bool, lines: list<array{product_id: int, variant_id?: int|null, quantity: string}>, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $from = Warehouse::query()->where('business_id', $businessId)->find($data['from_warehouse_id']);
        $to = Warehouse::query()->where('business_id', $businessId)->find($data['to_warehouse_id']);

        if ($from === null || $to === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('stock.warehouse_foreign'),
            ]);
        }

        if ((int) $from->getKey() === (int) $to->getKey()) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => trans('stock.transfer_same_warehouse'),
            ]);
        }

        $quarantine = null;

        if (($data['quarantine_warehouse_id'] ?? null) !== null) {
            $quarantine = Warehouse::query()->where('business_id', $businessId)->find($data['quarantine_warehouse_id']);

            if ($quarantine === null) {
                throw ValidationException::withMessages([
                    'quarantine_warehouse_id' => trans('stock.warehouse_foreign'),
                ]);
            }
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.transfer_empty'),
            ]);
        }

        $value = BigDecimal::zero();
        $normalized = [];

        foreach ($data['lines'] as $line) {
            $quantity = BigDecimal::of($line['quantity'])->toScale(3, RoundingMode::HalfUp);

            if ($quantity->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.transfer_quantity_positive'),
                ]);
            }

            $product = Product::query()
                ->where('business_id', $businessId)
                ->find($line['product_id']);

            if ($product === null) {
                throw ValidationException::withMessages([
                    'product_id' => trans('stock.product_foreign'),
                ]);
            }

            $balance = StockBalance::balanceFor(
                $businessId,
                (int) $from->getKey(),
                (int) $product->getKey(),
                $line['variant_id'] ?? null,
            );

            $unitCost = BigDecimal::of($balance->average_cost)->toScale(4, RoundingMode::HalfUp);
            $value = $value->plus($quantity->multipliedBy($unitCost));

            $normalized[] = [
                'product_id' => (int) $product->getKey(),
                'variant_id' => $line['variant_id'] ?? null,
                'quantity' => (string) $quantity,
                'unit_cost' => (string) $unitCost,
            ];
        }

        return DB::transaction(function () use ($business, $businessId, $data, $actor, $from, $to, $quarantine, $normalized, $value): StockTransfer {
            $needsApproval = $this->needsApproval($business, $value->abs());
            if (! $needsApproval) {
                StockTransferAvailability::assertSufficient($business, (int) $from->getKey(), $normalized);
            }

            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'stock_transfer', 'TRF-', 4,
            );

            $transfer = StockTransfer::query()->create([
                'business_id' => $businessId,
                'from_warehouse_id' => $from->getKey(),
                'to_warehouse_id' => $to->getKey(),
                'quarantine_warehouse_id' => $quarantine?->getKey(),
                'transfer_number' => 'TRF-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                'in_transit' => (bool) ($data['in_transit'] ?? false),
                'status' => $needsApproval ? StockTransfer::STATUS_PENDING_APPROVAL : StockTransfer::STATUS_APPROVED,
                'created_by' => $actor->getKey(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($normalized as $line) {
                $transfer->lines()->create($line);
            }

            return $transfer->fresh();
        });
    }

    private function needsApproval(Business $business, BigDecimal $amount): bool
    {
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', ApprovalRule::ACTION_STOCK_TRANSFER)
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
