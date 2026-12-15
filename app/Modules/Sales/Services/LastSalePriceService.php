<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The customer's price history for one item (F8.4, E8.9).
 *
 * A history point is one POSTED invoice line — drafts never feed
 * history (the F7.6 rule). The key is (business, customer,
 * product, variant, unit): a variant is a different item with its
 * own history, and a different unit is a different price. The
 * walk-in customer has no history: it is one shared record for
 * anonymous cash sales, and showing its "last price" would leak
 * one customer's price into another's sale.
 *
 * @phpstan-type HistoryPoint array{unit_price: string, unit_quantity: string, date: string, document_number: string, invoice_id: int}
 */
final class LastSalePriceService
{
    /**
     * @return array{last: HistoryPoint|null, average: string|null, last_three: list<HistoryPoint>}
     */
    public function history(Business $business, Customer $customer, int $productId, ?int $variantId, int $unitId): array
    {
        if ($customer->is_walk_in) {
            return ['last' => null, 'average' => null, 'last_three' => []];
        }

        $points = $this->points($business, $customer, $productId, $variantId, $unitId);

        $average = null;

        if ($points->isNotEmpty()) {
            $sum = $points->reduce(
                fn (BigDecimal $carry, array $point): BigDecimal => $carry->plus(BigDecimal::of($point['unit_price'])),
                BigDecimal::zero(),
            );

            $average = (string) $sum->dividedBy($points->count(), 4, RoundingMode::HalfUp)->toScale(4, RoundingMode::HalfUp);
        }

        return [
            'last' => $points->first(),
            'average' => $average,
            'last_three' => $points->all(),
        ];
    }

    public function lastPrice(Business $business, Customer $customer, int $productId, ?int $variantId, int $unitId): ?BigDecimal
    {
        $history = $this->history($business, $customer, $productId, $variantId, $unitId);

        return $history['last'] !== null ? BigDecimal::of($history['last']['unit_price']) : null;
    }

    /** @return Collection<int, HistoryPoint> */
    private function points(Business $business, Customer $customer, int $productId, ?int $variantId, int $unitId): Collection
    {
        return SalesInvoiceLine::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->where('sales_invoices.business_id', $business->getKey())
            ->where('sales_invoices.customer_id', $customer->getKey())
            ->where('sales_invoices.status', SalesInvoice::STATUS_POSTED)
            ->whereNotNull('sales_invoices.posted_at')
            ->where('sales_invoice_lines.product_id', $productId)
            ->where('sales_invoice_lines.variant_id', $variantId)
            ->where('sales_invoice_lines.unit_id', $unitId)
            ->orderByDesc('sales_invoices.posted_at')
            ->orderByDesc('sales_invoices.id')
            ->orderByDesc('sales_invoice_lines.id')
            ->limit(3)
            ->get([
                'sales_invoice_lines.unit_price',
                'sales_invoice_lines.unit_quantity',
                'sales_invoices.posted_at',
                'sales_invoices.document_number',
                'sales_invoices.id as invoice_id',
            ])
            // posted_at, document_number and
            // invoice_id are joined columns, not
            // line attributes — read them through
            // getAttribute so PHPStan stays honest.
            ->map(fn (SalesInvoiceLine $row): array => [
                'unit_price' => (string) $row->unit_price,
                'unit_quantity' => (string) $row->unit_quantity,
                'date' => CarbonImmutable::parse((string) $row->getAttribute('posted_at'))->toDateString(),
                'document_number' => (string) $row->getAttribute('document_number'),
                'invoice_id' => (int) $row->getAttribute('invoice_id'),
            ])
            ->values();
    }
}
