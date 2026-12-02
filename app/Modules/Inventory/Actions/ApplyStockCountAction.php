<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Applies a reviewed stock count (F6.6):
 * for every line with a non-zero variance,
 * ONE `count_adjustment` movement posts
 * through RecordStockMovementAction
 * (source_type `stock_count`, source_id =
 * the count id) and ONE adjustment journal
 * posts through the Phase 4 engine.
 *
 * The journal follows the F6.4 shape, but
 * the shortage policy does NOT apply here:
 * a count variance is a business loss/gain
 * by definition — gain Dr inventory (1310)
 * / Cr inventory adjustment (5300); loss
 * Dr 5300 / Cr 1310. F9.7's employee
 * charging is a separate, explicit act.
 *
 * Duplicate-apply prevention: apply refuses
 * a count whose status is not `reviewed`,
 * and each line refuses a second apply
 * (`applied` is already true) — a
 * double-click or a retry cannot post the
 * variance twice.
 */
final class ApplyStockCountAction extends Action
{
    protected function handle(mixed ...$args): StockCount
    {
        /** @var StockCount $count */
        /** @var User $actor */
        [$count, $actor] = $args;

        if ($count->status !== StockCount::STATUS_REVIEWED) {
            throw ValidationException::withMessages([
                'status' => trans('stock.count_not_reviewed'),
            ]);
        }

        $business = $count->business;

        return DeadlockRetry::run(fn () => DB::transaction(function () use ($business, $count, $actor): StockCount {
            // F6.9: all line keys in ONE
            // ascending pass, before any
            // movement is written.
            StockBalanceLocker::lockKeys($business, array_map(
                fn (StockCountLine $line): array => [(int) $count->warehouse_id, (int) $line->product_id, $line->variant_id],
                $count->lines->all(),
            ));

            $gainValue = BigDecimal::zero();
            $lossValue = BigDecimal::zero();

            foreach ($count->lines as $line) {
                if ($line->applied) {
                    throw ValidationException::withMessages([
                        'lines' => trans('stock.count_line_applied'),
                    ]);
                }

                $variance = BigDecimal::of($line->counted_quantity ?? '0.000')
                    ->minus(BigDecimal::of($line->snapshot_quantity))
                    ->toScale(3, RoundingMode::HalfUp);

                $line->update(['variance' => (string) $variance]);

                if ($variance->isZero()) {
                    $line->update(['applied' => true]);

                    continue;
                }

                $unitCost = $this->averageCost($business, $count, $line);

                $movement = app(RecordStockMovementAction::class)($business, [
                    'warehouse_id' => (int) $count->warehouse_id,
                    'product_id' => (int) $line->product_id,
                    'variant_id' => $line->variant_id,
                    'movement_type' => StockMovement::TYPE_COUNT_ADJUSTMENT,
                    'source_type' => 'stock_count',
                    'source_id' => (int) $count->getKey(),
                    'source_number' => $count->count_number,
                    'unit_quantity' => (string) $variance,
                    'unit_cost' => $unitCost,
                ], $actor);

                $lineValue = BigDecimal::of($unitCost)
                    ->multipliedBy($variance->abs())
                    ->toScale(4, RoundingMode::HalfUp);

                if ($variance->isNegative()) {
                    $lossValue = $lossValue->plus($lineValue);
                } else {
                    $gainValue = $gainValue->plus($lineValue);
                }

                $line->update([
                    'applied' => true,
                    'stock_movement_id' => $movement->getKey(),
                ]);
            }

            // ONE journal per count (the engine's unique index is on
            // source_type + source_id): the summed gains and losses
            // still balance — Dr inventory (gains) + Dr 5300 (losses)
            // = Cr 5300 (gains) + Cr 1310 (losses).
            if ($gainValue->isPositive() || $lossValue->isPositive()) {
                $this->postJournal($business, $count, $gainValue, $lossValue, $actor);
            }

            $count->update([
                'status' => StockCount::STATUS_APPLIED,
                'applied_by' => $actor->getKey(),
            ]);

            return $count->fresh();
        }));
    }

    private function averageCost(Business $business, StockCount $count, StockCountLine $line): string
    {
        $balance = StockBalance::balanceFor(
            (int) $business->getKey(),
            (int) $count->warehouse_id,
            (int) $line->product_id,
            $line->variant_id,
        );

        return (string) BigDecimal::of($balance->average_cost)->toScale(4, RoundingMode::HalfUp);
    }

    private function postJournal(Business $business, StockCount $count, BigDecimal $gainValue, BigDecimal $lossValue, User $actor): void
    {
        $inventory = AccountMappingResolver::accountFor($business, 'inventory');
        $adjustment = AccountMappingResolver::accountFor($business, 'inventory_adjustment');

        if ($inventory === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory']),
            ]);
        }

        if ($adjustment === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory_adjustment']),
            ]);
        }

        $lines = [];

        if ($gainValue->isPositive()) {
            $lines[] = ['gl_account_id' => (int) $inventory->getKey(), 'debit' => (string) $gainValue, 'credit' => '0'];
            $lines[] = ['gl_account_id' => (int) $adjustment->getKey(), 'debit' => '0', 'credit' => (string) $gainValue];
        }

        if ($lossValue->isPositive()) {
            $lines[] = ['gl_account_id' => (int) $adjustment->getKey(), 'debit' => (string) $lossValue, 'credit' => '0'];
            $lines[] = ['gl_account_id' => (int) $inventory->getKey(), 'debit' => '0', 'credit' => (string) $lossValue];
        }

        app(PostingService::class)->post(
            $business,
            'stock_count',
            (int) $count->getKey(),
            $count->count_number,
            $this->currency($business),
            '1',
            now()->toImmutable(),
            $lines,
            null,
            $actor,
        );
    }

    private function currency(Business $business): string
    {
        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()
            ->where('business_id', $business->getKey())
            ->first();

        return $settings !== null ? $settings->currency : 'EGP';
    }
}
