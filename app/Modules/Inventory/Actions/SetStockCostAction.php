<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCostAdjustment;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An explicit cost adjustment (F6.7,
 * E6.6): an authorized user sets a new
 * average cost for one key. The value
 * delta (on_hand × (new − old)) posts
 * as a balanced journal — gain: Dr
 * inventory / Cr inventory adjustment;
 * loss: Dr inventory adjustment / Cr
 * inventory — and the adjustment is
 * recorded, linked to the journal. A
 * zero delta or a zero on-hand updates
 * the cost with no journal.
 *
 * @param  array{warehouse_id: int, product_id: int, variant_id?: int|null, new_average_cost: string, notes?: string|null}  $data
 */
final class SetStockCostAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{warehouse_id: int, product_id: int, variant_id?: int|null, new_average_cost: string, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $warehouse = Warehouse::query()->where('business_id', $business->getKey())->find($data['warehouse_id']);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('stock.warehouse_foreign'),
            ]);
        }

        $product = Product::query()->where('business_id', $business->getKey())->find($data['product_id']);

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => trans('stock.product_foreign'),
            ]);
        }

        $newCost = BigDecimal::of($data['new_average_cost']);

        if ($newCost->isNegative()) {
            throw ValidationException::withMessages([
                'new_average_cost' => trans('stock.cost_negative'),
            ]);
        }

        $variantId = $data['variant_id'] ?? null;

        return DB::transaction(function () use ($business, $data, $actor, $warehouse, $product, $newCost, $variantId): StockCostAdjustment {
            // F6.9 (ADR-006): the document
            // sequence row comes BEFORE any
            // balance lock.
            [$number] = app(DocumentNumberService::class)->nextRaw(
                (int) $business->getKey(), null, 'cost_adjustment', 'CA-', 4,
            );
            $documentNumber = 'CA-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $balance = StockBalance::query()
                ->where('business_id', $business->getKey())
                ->where('warehouse_id', $warehouse->getKey())
                ->where('product_id', $product->getKey())
                ->where('variant_key', $variantId ?? 0)
                ->lockForUpdate()
                ->first();

            $oldCost = $balance !== null ? BigDecimal::of($balance->average_cost) : BigDecimal::zero();
            $onHand = $balance !== null ? BigDecimal::of($balance->on_hand) : BigDecimal::zero();
            $delta = $onHand->multipliedBy($newCost->minus($oldCost))->toScale(4, RoundingMode::HalfUp);

            $adjustment = StockCostAdjustment::create([
                'business_id' => $business->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'product_id' => $product->getKey(),
                'variant_id' => $variantId,
                'old_average_cost' => (string) $oldCost->toScale(4, RoundingMode::HalfUp),
                'new_average_cost' => (string) $newCost->toScale(4, RoundingMode::HalfUp),
                'on_hand' => (string) $onHand->toScale(3, RoundingMode::HalfUp),
                'value_delta' => (string) $delta,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            if (! $delta->isZero()) {
                $journal = $this->postJournal($business, $adjustment, $delta, $documentNumber, $actor);
                $adjustment->update(['journal_entry_id' => $journal->getKey()]);
            }

            if ($balance !== null) {
                $balance->update(['average_cost' => (string) $newCost->toScale(4, RoundingMode::HalfUp)]);
            }

            AuditLogger::record('stock.cost_adjusted', $adjustment, [
                'old_average_cost' => (string) $oldCost->toScale(4, RoundingMode::HalfUp),
                'new_average_cost' => (string) $newCost->toScale(4, RoundingMode::HalfUp),
            ], $actor, (int) $business->getKey());

            return $adjustment;
        });
    }

    /**
     * @return JournalEntry
     */
    private function postJournal(Business $business, StockCostAdjustment $adjustment, BigDecimal $delta, string $documentNumber, User $actor)
    {
        $inventory = AccountMappingResolver::accountFor($business, 'inventory');
        $gain = AccountMappingResolver::accountFor($business, 'inventory_adjustment');

        if ($inventory === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory']),
            ]);
        }

        if ($gain === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory_adjustment']),
            ]);
        }

        $value = (string) $delta->abs()->toScale(4, RoundingMode::HalfUp);

        $lines = $delta->isPositive()
            ? [
                ['gl_account_id' => (int) $inventory->getKey(), 'debit' => $value, 'credit' => '0'],
                ['gl_account_id' => (int) $gain->getKey(), 'debit' => '0', 'credit' => $value],
            ]
            : [
                ['gl_account_id' => (int) $gain->getKey(), 'debit' => $value, 'credit' => '0'],
                ['gl_account_id' => (int) $inventory->getKey(), 'debit' => '0', 'credit' => $value],
            ];

        return app(PostingService::class)->post(
            $business,
            'cost_adjustment',
            (int) $adjustment->getKey(),
            $documentNumber,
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
