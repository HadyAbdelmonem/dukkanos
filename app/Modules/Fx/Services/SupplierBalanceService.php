<?php

declare(strict_types=1);

namespace App\Modules\Fx\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Supplier balances per currency (F14.2): the outstanding of every
 * posted purchase invoice (net of returns and credit notes, per the
 * registry) minus the active allocations in the SAME currency,
 * grouped by the invoice currency. The base equivalent of each
 * currency's outstanding is converted at EACH document's stored
 * rate — the exact base value, never a re-valued one. A currency
 * with no outstanding is omitted.
 *
 * @return list<array{currency: string, outstanding: string, base_outstanding: string, documents: list<array{document_number: string, total: string, outstanding: string, exchange_rate: string}>}>
 */
final class SupplierBalanceService
{
    /**
     * @return list<array{currency: string, outstanding: string, base_outstanding: string, documents: list<array{document_number: string, total: string, outstanding: string, exchange_rate: string}>}>
     */
    public function balancesFor(Business $business, Supplier $supplier): array
    {
        $byCurrency = [];

        foreach (AllocatableDocumentRegistry::listForParty($business, 'supplier', (int) $supplier->getKey()) as $document) {
            $resolved = AllocatableDocumentRegistry::resolve($business, $document['type'], $document['id']);

            if ($resolved === null) {
                continue;
            }

            $outstanding = BigDecimal::of($resolved['outstanding']);

            if (! $outstanding->isPositive()) {
                continue;
            }

            $currency = $resolved['currency'];
            $rate = BigDecimal::of($this->documentRate($business, $document));

            $byCurrency[$currency] ??= [
                'currency' => $currency,
                'outstanding' => BigDecimal::zero(),
                'base_outstanding' => BigDecimal::zero(),
                'documents' => [],
            ];

            // The base equivalent uses the DOCUMENT's stored rate —
            // the rate the payable was recorded at — not today's
            // rate and not the rate in force at the issue date.
            $byCurrency[$currency]['outstanding'] = $byCurrency[$currency]['outstanding']->plus($outstanding);
            $byCurrency[$currency]['base_outstanding'] = $byCurrency[$currency]['base_outstanding']->plus(
                $outstanding->multipliedBy($rate)->toScale(4, RoundingMode::HalfUp)
            );
            $byCurrency[$currency]['documents'][] = [
                'document_number' => $resolved['document_number'],
                'total' => (string) BigDecimal::of($resolved['total'])->toScale(4),
                'outstanding' => (string) $outstanding->toScale(4),
                'exchange_rate' => (string) $rate->toScale(8, RoundingMode::HalfUp),
            ];
        }

        $result = [];

        foreach ($byCurrency as $row) {
            $result[] = [
                'currency' => $row['currency'],
                'outstanding' => (string) $row['outstanding']->toScale(4),
                'base_outstanding' => (string) $row['base_outstanding']->toScale(4),
                'documents' => $row['documents'],
            ];
        }

        usort($result, fn (array $a, array $b) => strcmp($a['currency'], $b['currency']));

        return $result;
    }

    /**
     * The document's stored exchange rate (purchase invoices carry
     * it; other document types default to 1).
     *
     * @param  array{type: string, id: int|string, document_number: string, total: string, currency: string, issued_at: string, due_at: string|null}  $document
     */
    private function documentRate(Business $business, array $document): string
    {
        if ($document['type'] !== 'purchase_invoice') {
            return '1.00000000';
        }

        $invoice = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->find($document['id']);

        return $invoice !== null
            ? (string) $invoice->exchange_rate
            : '1.00000000';
    }
}
