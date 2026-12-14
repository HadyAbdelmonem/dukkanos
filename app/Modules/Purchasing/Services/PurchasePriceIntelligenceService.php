<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Supplier price intelligence (F7.6).
 * Every price point is a POSTED purchase
 * invoice line's `cost_snapshot` — the
 * landed cost per BASE unit (freight +
 * discount in, tax out). All comparisons
 * are per base unit, so units never
 * mismatch; a comparison runs only over
 * points in the business base currency
 * (a point in another currency is listed,
 * never compared — E7.7). A draft invoice
 * never feeds the history.
 */
final class PurchasePriceIntelligenceService
{
    /**
     * @return array{last_from_supplier: array{cost: string, date: string, currency: string, document_number: string}|null, last_from_any: array{cost: string, date: string, currency: string, document_number: string}|null, lowest_12m: string|null, average_cost: string|null, threshold: string}
     */
    public function summary(Business $business, int $productId, ?int $variantId, ?int $supplierId): array
    {
        $history = $this->history($business, $productId, $variantId, null, true);

        $lastFromSupplier = null;

        if ($supplierId !== null) {
            foreach ($history as $point) {
                if ((int) $point['supplier_id'] === $supplierId) {
                    $lastFromSupplier = $point;
                    break;
                }
            }
        }

        $twelveMonthsAgo = CarbonImmutable::now()->subMonths(12)->toDateString();
        $lowest = null;

        foreach ($history as $point) {
            if ($point['date'] < $twelveMonthsAgo) {
                continue;
            }

            $cost = BigDecimal::of($point['cost']);

            if ($lowest === null || $cost->compareTo($lowest) < 0) {
                $lowest = $cost;
            }
        }

        return [
            'last_from_supplier' => $lastFromSupplier !== null ? $this->pointShape($lastFromSupplier) : null,
            'last_from_any' => $history !== [] ? $this->pointShape($history[0]) : null,
            'lowest_12m' => $lowest !== null ? $lowest->toScale(4)->__toString() : null,
            'average_cost' => $this->averageCost($business, $productId, $variantId),
            'threshold' => $this->threshold($business),
        ];
    }

    /**
     * The newest posted purchase cost per product, for a list of
     * products — one query for the whole page instead of a summary()
     * per product. The dashboard asks for this for every product that
     * needs reordering: on a 10,000-product shop that was 10,000
     * history() queries plus 10,000 averageCost() queries, which is
     * what made the dashboard take a minute.
     *
     * Same rows and same order as history(..., baseCurrencyOnly:
     * true) for a variant-less product, so the first row per product
     * is the same `last_from_any` the summary returns.
     *
     * @param  list<int>  $productIds
     * @return array<int, string> product id => cost at 4dp
     */
    public function lastCostsFor(Business $business, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = DB::table('purchase_invoice_lines')
            ->join('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
            ->where('purchase_invoices.business_id', $business->getKey())
            ->where('purchase_invoices.status', PurchaseInvoice::STATUS_POSTED)
            ->whereIn('purchase_invoice_lines.product_id', $productIds)
            ->whereNull('purchase_invoice_lines.variant_id')
            ->where('purchase_invoices.currency', $business->base_currency)
            ->orderByDesc('purchase_invoices.posted_at')
            ->orderByDesc('purchase_invoices.id')
            ->orderByDesc('purchase_invoice_lines.id')
            ->select([
                'purchase_invoice_lines.product_id as product_id',
                'purchase_invoice_lines.cost_snapshot as cost',
            ])
            ->get();

        $lastCosts = [];

        foreach ($rows as $row) {
            $productId = (int) $row->product_id;

            // Newest first: the first row for a product is the last
            // purchase, exactly like last_from_any.
            if (array_key_exists($productId, $lastCosts)) {
                continue;
            }

            $lastCosts[$productId] = BigDecimal::of((string) $row->cost)->toScale(4)->__toString();
        }

        return $lastCosts;
    }

    /**
     * The posted price history for a
     * product (+variant), newest first.
     * Points in another currency are
     * included with their currency, but
     * `$baseCurrencyOnly` keeps the
     * comparison set to the base currency.
     *
     * @return list<array{cost: string, date: string, currency: string, supplier_id: int, supplier_name: string, document_number: string, base_quantity: string, invoice_id: int}>
     */
    public function history(Business $business, int $productId, ?int $variantId, ?int $supplierId, bool $baseCurrencyOnly = false): array
    {
        $rows = DB::table('purchase_invoice_lines')
            ->join('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchase_invoices.supplier_id')
            ->where('purchase_invoices.business_id', $business->getKey())
            ->where('purchase_invoices.status', PurchaseInvoice::STATUS_POSTED)
            ->where('purchase_invoice_lines.product_id', $productId)
            ->when($variantId !== null, fn ($query) => $query->where('purchase_invoice_lines.variant_id', $variantId))
            ->when($variantId === null, fn ($query) => $query->whereNull('purchase_invoice_lines.variant_id'))
            ->when($supplierId !== null, fn ($query) => $query->where('purchase_invoices.supplier_id', $supplierId))
            ->when($baseCurrencyOnly, fn ($query) => $query->where('purchase_invoices.currency', $business->base_currency))
            ->orderByDesc('purchase_invoices.posted_at')
            ->orderByDesc('purchase_invoices.id')
            ->orderByDesc('purchase_invoice_lines.id')
            ->select([
                'purchase_invoice_lines.cost_snapshot as cost',
                'purchase_invoices.posted_at as date',
                'purchase_invoices.currency as currency',
                'purchase_invoices.supplier_id as supplier_id',
                'suppliers.name as supplier_name',
                'purchase_invoices.document_number as document_number',
                'purchase_invoice_lines.base_quantity as base_quantity',
                'purchase_invoices.id as invoice_id',
            ])
            ->get();

        // sqlite's NUMERIC affinity stores
        // 25.0000 as 25, so the cost and the
        // quantity are re-scaled here (the
        // same 4dp / 3dp the columns carry).
        return $rows->map(fn ($row): array => [
            'cost' => BigDecimal::of((string) $row->cost)->toScale(4)->__toString(),
            'date' => CarbonImmutable::parse((string) $row->date)->toDateString(),
            'currency' => (string) $row->currency,
            'supplier_id' => (int) $row->supplier_id,
            'supplier_name' => (string) $row->supplier_name,
            'document_number' => (string) $row->document_number,
            'base_quantity' => BigDecimal::of((string) $row->base_quantity)->toScale(3)->__toString(),
            'invoice_id' => (int) $row->invoice_id,
        ])->all();
    }

    /**
     * The change % of a new cost vs the
     * last purchase cost (2dp). Null when
     * there is no previous purchase, or
     * the previous cost is zero.
     */
    public function changePercent(string $newCost, ?string $lastCost): ?string
    {
        if ($lastCost === null) {
            return null;
        }

        $last = BigDecimal::of($lastCost);

        if ($last->isZero()) {
            return null;
        }

        return BigDecimal::of($newCost)
            ->minus($last)
            ->dividedBy($last, 4, RoundingMode::HalfUp)
            ->multipliedBy('100')
            ->toScale(2, RoundingMode::HalfUp)
            ->__toString();
    }

    public function isFlagged(Business $business, ?string $changePercent): bool
    {
        if ($changePercent === null) {
            return false;
        }

        return BigDecimal::of($changePercent)->abs()
            ->compareTo(BigDecimal::of($this->threshold($business))) >= 0;
    }

    /**
     * For each line of a posted invoice,
     * the previous purchase cost (the
     * latest posted line for the same
     * product + supplier BEFORE this
     * invoice), the change %, and the
     * suggested selling price that keeps
     * the product's target margin
     * (null when no margin is set).
     *
     * @return list<array{product_id: int, variant_id: int|null, product_name: string, cost: string, previous_cost: string|null, change_percent: string|null, flagged: bool, suggested_price: string|null, price_list_id: int|null, base_unit_id: int|null}>
     */
    public function costChangesForInvoice(PurchaseInvoice $invoice): array
    {
        $business = $invoice->business;
        $changes = [];

        foreach ($invoice->lines as $line) {
            $previous = $this->previousCost(
                $business,
                (int) $line->product_id,
                $line->variant_id !== null ? (int) $line->variant_id : null,
                (int) $invoice->supplier_id,
                (int) $invoice->getKey(),
            );

            $change = $this->changePercent((string) $line->cost_snapshot, $previous);

            $suggestion = $this->suggestedSellingPrice(
                $business,
                (int) $line->product_id,
                $line->variant_id !== null ? (int) $line->variant_id : null,
                (string) $line->cost_snapshot,
            );

            $changes[] = [
                'product_id' => (int) $line->product_id,
                'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                'product_name' => $line->product !== null ? $line->product->name_ar : '',
                'cost' => (string) $line->cost_snapshot,
                'previous_cost' => $previous,
                'change_percent' => $change,
                'flagged' => $this->isFlagged($business, $change),
                'suggested_price' => $suggestion['price'],
                'price_list_id' => $suggestion['price_list_id'],
                'base_unit_id' => $suggestion['base_unit_id'],
            ];
        }

        return $changes;
    }

    /**
     * The latest posted cost for a product
     * + supplier, excluding one invoice
     * (the invoice being compared against).
     */
    public function previousCost(Business $business, int $productId, ?int $variantId, int $supplierId, ?int $excludeInvoiceId = null): ?string
    {
        $row = DB::table('purchase_invoice_lines')
            ->join('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_invoice_lines.purchase_invoice_id')
            ->where('purchase_invoices.business_id', $business->getKey())
            ->where('purchase_invoices.status', PurchaseInvoice::STATUS_POSTED)
            ->where('purchase_invoices.supplier_id', $supplierId)
            ->where('purchase_invoices.currency', $business->base_currency)
            ->where('purchase_invoice_lines.product_id', $productId)
            ->when($variantId !== null, fn ($query) => $query->where('purchase_invoice_lines.variant_id', $variantId))
            ->when($variantId === null, fn ($query) => $query->whereNull('purchase_invoice_lines.variant_id'))
            ->when($excludeInvoiceId !== null, fn ($query) => $query->where('purchase_invoices.id', '!=', $excludeInvoiceId))
            ->orderByDesc('purchase_invoices.posted_at')
            ->orderByDesc('purchase_invoices.id')
            ->orderByDesc('purchase_invoice_lines.id')
            ->select('purchase_invoice_lines.cost_snapshot')
            ->first();

        return $row === null ? null : BigDecimal::of((string) $row->cost_snapshot)->toScale(4)->__toString();
    }

    /**
     * The selling price that keeps the
     * target margin on a cost: cost /
     * (1 − margin/100). The margin comes
     * from the base-unit price row on the
     * first active price list; null when
     * no margin is set.
     *
     * @return array{price: string|null, price_list_id: int|null, base_unit_id: int|null}
     */
    public function suggestedSellingPrice(Business $business, int $productId, ?int $variantId, string $cost): array
    {
        $list = PriceList::query()
            ->where('business_id', $business->getKey())
            ->where('status', PriceList::STATUS_ACTIVE)
            ->orderBy('id')
            ->first();

        if ($list === null) {
            return ['price' => null, 'price_list_id' => null, 'base_unit_id' => null];
        }

        $baseUnit = ProductUnit::query()
            ->where('product_id', $productId)
            ->where('unit_role', ProductUnit::ROLE_BASE)
            ->first();

        if ($baseUnit === null) {
            return ['price' => null, 'price_list_id' => (int) $list->getKey(), 'base_unit_id' => null];
        }

        $row = ProductPrice::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->where('unit_id', $baseUnit->unit_id)
            ->where('price_list_id', $list->getKey())
            ->first();

        if ($row === null || $row->target_margin_percent === null) {
            return ['price' => null, 'price_list_id' => (int) $list->getKey(), 'base_unit_id' => (int) $baseUnit->unit_id];
        }

        $margin = BigDecimal::of($row->target_margin_percent)->dividedBy('100', 4, RoundingMode::HalfUp);
        $denominator = BigDecimal::one()->minus($margin);

        if ($denominator->isZero() || $denominator->isNegative()) {
            return ['price' => null, 'price_list_id' => (int) $list->getKey(), 'base_unit_id' => (int) $baseUnit->unit_id];
        }

        return [
            'price' => BigDecimal::of($cost)
                ->dividedBy($denominator, 2, RoundingMode::HalfUp)
                ->__toString(),
            'price_list_id' => (int) $list->getKey(),
            'base_unit_id' => (int) $baseUnit->unit_id,
        ];
    }

    /**
     * The product's weighted-average cost
     * across its warehouses (the F6.7
     * average, weighted by on-hand).
     */
    public function averageCost(Business $business, int $productId, ?int $variantId): ?string
    {
        $balances = StockBalance::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $productId)
            ->where('variant_key', $variantId ?? 0)
            ->where('on_hand', '>', '0')
            ->get(['on_hand', 'average_cost']);

        $totalQuantity = BigDecimal::zero();
        $totalValue = BigDecimal::zero();

        foreach ($balances as $balance) {
            $quantity = BigDecimal::of($balance->on_hand);
            $totalQuantity = $totalQuantity->plus($quantity);
            $totalValue = $totalValue->plus($quantity->multipliedBy(BigDecimal::of($balance->average_cost)));
        }

        if ($totalQuantity->isZero()) {
            return null;
        }

        return $totalValue->dividedBy($totalQuantity, 4, RoundingMode::HalfUp)->__toString();
    }

    public function threshold(Business $business): string
    {
        $settings = $business->settings;

        if ($settings === null || $settings->price_change_threshold_percent === null) {
            return '5.00';
        }

        return (string) $settings->price_change_threshold_percent;
    }

    /**
     * @param  array{cost: string, date: string, currency: string, document_number: string}  $point
     * @return array{cost: string, date: string, currency: string, document_number: string}
     */
    private function pointShape(array $point): array
    {
        return [
            'cost' => $point['cost'],
            'date' => $point['date'],
            'currency' => $point['currency'],
            'document_number' => $point['document_number'],
        ];
    }
}
