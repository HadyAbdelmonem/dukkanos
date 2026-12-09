<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bulk price updates (F3.3, E3.5 + E3.6). Preview is a pure
 * computation; apply recomputes with the same function and
 * writes the result in one transaction; undo is a new audited
 * reversal under a new batch id.
 *
 * Filters: `category_id`, `brand_id`, `supplier_id`
 * (product.default_supplier_id), `product_ids` (explicit set).
 * Modes: `percentage` (+/− %, e.g. 10 = +10%) or `fixed`
 * (+/− amount). Rounding step (e.g. 0.5, 1, 0.25, 0.05;
 * 0.01 = no rounding): new prices round half-up to the
 * nearest multiple of the step. A computed price below its
 * floor is clamped UP to the floor and flagged.
 */
final class BulkPriceUpdateService
{
    public function __construct(
        private readonly PriceHistoryService $history,
    ) {}

    /**
     * The pure preview computation. Returns rows:
     * `product_price_id`, `product_id`, `product_name`,
     * `unit_name`, `price_list_name`, `old_price`,
     * `new_price`, `clamped`.
     *
     * @param  array{category_id?: int|null, brand_id?: int|null, supplier_id?: int|null, price_list_id?: int|null, product_ids?: array<int>}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function preview(
        Business $business,
        array $filters,
        string $mode,
        string $amount,
        string $roundingStep,
    ): array {
        $rows = $this->targetRows($business, $filters);
        $result = [];

        foreach ($rows as $row) {
            $new = $this->computeNewPrice($row, $mode, $amount, $roundingStep);

            $result[] = [
                'product_price_id' => $row->getKey(),
                'product_id' => $row->product_id,
                'product_name' => $row->product->name_ar,
                'unit_name' => $row->unit->name_ar,
                'price_list_name' => $row->priceList->name,
                'old_price' => $row->price,
                'new_price' => $new['price'],
                'clamped' => $new['clamped'],
            ];
        }

        return $result;
    }

    /**
     * Apply a bulk update atomically. Returns the batch id.
     * The preview is recomputed here with the same pure
     * function, so the applied values are exactly the
     * previewed ones for the same data (E3.5).
     *
     * @param  array{category_id?: int|null, brand_id?: int|null, supplier_id?: int|null, price_list_id?: int|null, product_ids?: array<int>}  $filters
     */
    public function apply(
        Business $business,
        array $filters,
        string $mode,
        string $amount,
        string $roundingStep,
        User $actor,
        ?string $reason = null,
    ): string {
        $batchId = (string) Str::uuid();

        DB::transaction(function () use ($business, $filters, $mode, $amount, $roundingStep, $actor, $reason, $batchId): void {
            $preview = $this->preview($business, $filters, $mode, $amount, $roundingStep);

            foreach ($preview as $change) {
                $row = ProductPrice::query()->findOrFail($change['product_price_id']);
                $old = $row->price;
                $row->update(['price' => $change['new_price']]);

                $this->history->recordPriceChange($row, $old, $actor, $reason, $batchId);
            }

            AuditLogger::record('prices.bulk_updated', null, [
                'batch_id' => ['old' => null, 'new' => $batchId],
                'changes' => ['old' => null, 'new' => count($preview)],
            ], $actor, $business->getKey());
        });

        return $batchId;
    }

    /**
     * Undo a bulk update by reversal: restores each row to
     * its pre-update value as a NEW bulk update under a NEW
     * batch id. The original history is never deleted or
     * rewritten (E3.6). Returns the new batch id.
     */
    public function undo(
        Business $business,
        string $batchId,
        User $actor,
        ?string $reason = null,
    ): string {
        $newBatchId = (string) Str::uuid();

        DB::transaction(function () use ($business, $batchId, $actor, $reason, $newBatchId): void {
            $entries = PriceHistory::query()
                ->where('business_id', $business->getKey())
                ->where('batch_id', $batchId)
                ->where('change_type', PriceHistory::TYPE_PRICE)
                ->orderBy('id')
                ->get();

            if ($entries->isEmpty()) {
                throw ValidationException::withMessages([
                    'batch_id' => trans('pricing.batch_not_found'),
                ]);
            }

            foreach ($entries as $entry) {
                $row = $entry->product_price_id !== null
                    ? ProductPrice::query()->find($entry->product_price_id)
                    : null;

                if ($row === null) {
                    continue;
                }

                $old = $row->price;

                if ($entry->old_value === null) {
                    $row->delete();
                } else {
                    $row->update(['price' => $entry->old_value]);
                }

                $this->history->record(
                    $business->getKey(),
                    PriceHistory::TYPE_PRICE,
                    $actor,
                    [
                        'product_id' => $entry->product_id,
                        'product_price_id' => $entry->product_price_id,
                        'variant_id' => $entry->variant_id,
                        'unit_id' => $entry->unit_id,
                        'price_list_id' => $entry->price_list_id,
                        'old_value' => $old,
                        'new_value' => $entry->old_value,
                        'reason' => $reason ?? trans('pricing.undo_reason', ['batch' => $batchId]),
                        'batch_id' => $newBatchId,
                    ],
                );
            }

            AuditLogger::record('prices.bulk_undone', null, [
                'batch_id' => ['old' => $batchId, 'new' => $newBatchId],
            ], $actor, $business->getKey());
        });

        return $newBatchId;
    }

    /**
     * @param  array{category_id?: int|null, brand_id?: int|null, supplier_id?: int|null, price_list_id?: int|null, product_ids?: array<int>}  $filters
     * @return Collection<int, ProductPrice>
     */
    private function targetRows(Business $business, array $filters)
    {
        $query = ProductPrice::query()
            ->where('product_prices.business_id', $business->getKey())
            ->with(['product:id,name_ar,category_id,brand_id,default_supplier_id', 'unit:id,name_ar', 'priceList:id,name'])
            ->join('products', 'products.id', '=', 'product_prices.product_id')
            ->orderBy('product_prices.id');

        if (! empty($filters['category_id'])) {
            $query->where('products.category_id', $filters['category_id']);
        }
        if (! empty($filters['brand_id'])) {
            $query->where('products.brand_id', $filters['brand_id']);
        }
        if (! empty($filters['supplier_id'])) {
            $query->where('products.default_supplier_id', $filters['supplier_id']);
        }
        if (! empty($filters['price_list_id'])) {
            $query->where('product_prices.price_list_id', $filters['price_list_id']);
        }
        if (! empty($filters['product_ids'])) {
            $query->whereIn('products.id', $filters['product_ids']);
        }

        return $query->get(['product_prices.*']);
    }

    /** @return array{price: string, clamped: bool} */
    private function computeNewPrice(ProductPrice $row, string $mode, string $amount, string $roundingStep): array
    {
        $old = BigDecimal::of($row->price);

        $new = $mode === 'percentage'
            ? $old->multipliedBy(
                BigDecimal::one()->plus(BigDecimal::of($amount)->dividedBy(100, 8, RoundingMode::HalfUp)),
            )
            : $old->plus(BigDecimal::of($amount));

        if ($new->isLessThan(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('pricing.negative_price'),
            ]);
        }

        $clamped = false;
        if ($row->minimum_price !== null && $new->isLessThan(BigDecimal::of($row->minimum_price))) {
            $new = BigDecimal::of($row->minimum_price);
            $clamped = true;
        }

        $step = BigDecimal::of($roundingStep);
        if ($step->isGreaterThan(BigDecimal::of('0.01'))) {
            $new = $new->dividedBy($step, 0, RoundingMode::HalfUp)->multipliedBy($step);
        }

        return [
            'price' => (string) $new->toScale(4, RoundingMode::HalfUp),
            'clamped' => $clamped,
        ];
    }
}
