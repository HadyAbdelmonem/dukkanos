<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Support\UnitConversionService;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Purchasing\Models\SupplierRma;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Build RMA lines from the client's
 * quantities (F7.7), shared by the create
 * and update actions. The client sends
 * quantities only — the cost, the
 * conversion and the cap all come from
 * the linked invoice line, never from
 * the client.
 *
 * The cap mirrors the F7.5 returnable
 * rule: the smaller of the key's
 * returnable pool (the received
 * quantity minus what earlier
 * LOGGED-or-later RMAs already claimed
 * for the key on this invoice) and the
 * invoice line's own remainder. A draft
 * RMA reserves nothing — only a logged
 * RMA claims the goods.
 *
 * @param  list<array{purchase_invoice_line_id: int, unit_id?: int|null, unit_quantity: string, defect_description?: string|null, serial_number?: string|null}>  $lines
 * @return list<array{product_id: int, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor_snapshot: string, base_quantity: string, cost_snapshot: string, defect_description: string|null, serial_number: string|null, purchase_invoice_line_id: int}>
 */
final class SupplierRmaLineBuilder
{
    public function __construct(
        private readonly UnitConversionService $units,
    ) {}

    /**
     * @param  list<array{purchase_invoice_line_id: int, unit_id?: int|null, unit_quantity: string, defect_description?: string|null, serial_number?: string|null}>  $lines
     * @return list<array{product_id: int, variant_id: int|null, unit_id: int|null, unit_quantity: string, conversion_factor_snapshot: string, base_quantity: string, cost_snapshot: string, defect_description: string|null, serial_number: string|null, purchase_invoice_line_id: int}>
     */
    public function build(Business $business, PurchaseInvoice $invoice, array $lines, ?int $excludeRmaId = null): array
    {
        $returnable = $this->returnableByKey($invoice, $excludeRmaId);
        $consumed = [];
        $built = [];

        foreach ($lines as $line) {
            $invoiceLineId = (int) $line['purchase_invoice_line_id'];

            if (isset($consumed['line:'.$invoiceLineId])) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.rma_line_duplicate'),
                ]);
            }

            $invoiceLine = PurchaseInvoiceLine::query()
                ->where('purchase_invoice_id', $invoice->getKey())
                ->find($invoiceLineId);

            if ($invoiceLine === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.rma_line_foreign'),
                ]);
            }

            $unitQuantity = (string) $line['unit_quantity'];

            if (BigDecimal::of($unitQuantity)->compareTo(BigDecimal::zero()) <= 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.quantity_positive'),
                ]);
            }

            $unitId = ($line['unit_id'] ?? null) !== null ? (int) $line['unit_id'] : null;

            try {
                if ($unitId !== null) {
                    $snapshot = $this->units->snapshot($invoiceLine->product, $unitId, $unitQuantity);
                    $conversionFactor = (string) $snapshot->conversionFactor;
                    $baseQuantity = $snapshot->baseQuantity->toStorageString();
                } else {
                    $conversionFactor = (string) $invoiceLine->conversion_factor_snapshot;
                    $baseQuantity = BigDecimal::of($unitQuantity)
                        ->multipliedBy(BigDecimal::of($invoiceLine->conversion_factor_snapshot))
                        ->toScale(3, RoundingMode::HalfUp)
                        ->__toString();
                }
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.unit_unknown'),
                ]);
            }

            $base = BigDecimal::of($baseQuantity);
            $key = $invoiceLine->product_id.':'.($invoiceLine->variant_id ?? 0);

            $claimedForLine = BigDecimal::of((string) DB::table('supplier_rma_lines')
                ->join('supplier_rmas', 'supplier_rmas.id', '=', 'supplier_rma_lines.supplier_rma_id')
                ->whereIn('supplier_rmas.status', self::claimingStatuses())
                ->where('supplier_rma_lines.purchase_invoice_line_id', $invoiceLine->getKey())
                ->when($excludeRmaId !== null, fn ($query) => $query->where('supplier_rmas.id', '!=', $excludeRmaId))
                ->sum('supplier_rma_lines.base_quantity'));

            $lineLeft = BigDecimal::of($invoiceLine->base_quantity)->minus($claimedForLine);
            $left = ($returnable[$key] ?? BigDecimal::zero())
                ->minus($consumed[$key] ?? BigDecimal::zero());

            if ($lineLeft->compareTo($left) < 0) {
                $left = $lineLeft;
            }

            if ($base->compareTo($left) > 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.rma_exceeds_received'),
                ]);
            }

            $consumed[$key] = ($consumed[$key] ?? BigDecimal::zero())->plus($base);
            $consumed['line:'.$invoiceLineId] = true;

            $built[] = [
                'product_id' => (int) $invoiceLine->product_id,
                'variant_id' => $invoiceLine->variant_id !== null ? (int) $invoiceLine->variant_id : null,
                'unit_id' => $unitId,
                'unit_quantity' => $unitQuantity,
                'conversion_factor_snapshot' => $conversionFactor,
                'base_quantity' => $baseQuantity,
                'cost_snapshot' => (string) $invoiceLine->cost_snapshot,
                'defect_description' => $line['defect_description'] ?? null,
                'serial_number' => $line['serial_number'] ?? null,
                'purchase_invoice_line_id' => $invoiceLineId,
            ];
        }

        return $built;
    }

    /** The statuses that claim the goods (a draft RMA reserves nothing). */
    /** @return list<string> */
    public static function claimingStatuses(): array
    {
        return [
            SupplierRma::STATUS_LOGGED,
            SupplierRma::STATUS_SENT,
            SupplierRma::STATUS_REPLACED,
            SupplierRma::STATUS_CREDITED,
            SupplierRma::STATUS_REPAIRED,
            SupplierRma::STATUS_REJECTED,
            SupplierRma::STATUS_CLOSED,
        ];
    }

    /**
     * The returnable base quantity per key
     * for one invoice: the received quantity
     * minus what earlier LOGGED-or-later
     * RMAs already claimed for the key on
     * this invoice.
     *
     * @return array<string, BigDecimal>
     */
    public function returnableByKey(PurchaseInvoice $invoice, ?int $excludeRmaId = null): array
    {
        $received = [];

        if ($invoice->purchase_order_id !== null) {
            $rows = DB::table('purchase_receipt_lines')
                ->join('purchase_receipts', 'purchase_receipts.id', '=', 'purchase_receipt_lines.purchase_receipt_id')
                ->leftJoin('purchase_invoices', 'purchase_invoices.id', '=', 'purchase_receipts.purchase_invoice_id')
                ->where('purchase_receipts.status', 'posted')
                ->where(function ($query) use ($invoice): void {
                    $query->where('purchase_receipts.purchase_order_id', $invoice->purchase_order_id)
                        ->orWhere('purchase_invoices.purchase_order_id', $invoice->purchase_order_id);
                })
                ->selectRaw('purchase_receipt_lines.product_id, purchase_receipt_lines.variant_id, SUM(purchase_receipt_lines.base_quantity) as received_qty')
                ->groupBy('purchase_receipt_lines.product_id', 'purchase_receipt_lines.variant_id')
                ->get();

            foreach ($rows as $row) {
                $received[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->received_qty);
            }
        } else {
            foreach ($invoice->lines as $line) {
                $key = $line->product_id.':'.($line->variant_id ?? 0);
                $received[$key] = ($received[$key] ?? BigDecimal::zero())->plus(BigDecimal::of($line->base_quantity));
            }
        }

        $claimed = [];

        $claimRows = DB::table('supplier_rma_lines')
            ->join('supplier_rmas', 'supplier_rmas.id', '=', 'supplier_rma_lines.supplier_rma_id')
            ->join('purchase_invoice_lines', 'purchase_invoice_lines.id', '=', 'supplier_rma_lines.purchase_invoice_line_id')
            ->where('purchase_invoice_lines.purchase_invoice_id', $invoice->getKey())
            ->whereIn('supplier_rmas.status', self::claimingStatuses())
            ->when($excludeRmaId !== null, fn ($query) => $query->where('supplier_rmas.id', '!=', $excludeRmaId))
            ->selectRaw('supplier_rma_lines.product_id, supplier_rma_lines.variant_id, SUM(supplier_rma_lines.base_quantity) as claimed_qty')
            ->groupBy('supplier_rma_lines.product_id', 'supplier_rma_lines.variant_id')
            ->get();

        foreach ($claimRows as $row) {
            $claimed[$row->product_id.':'.($row->variant_id ?? 0)] = BigDecimal::of((string) $row->claimed_qty);
        }

        $returnable = [];

        foreach ($received as $key => $quantity) {
            $left = $quantity->minus($claimed[$key] ?? BigDecimal::zero());
            $returnable[$key] = $left->isNegative() ? BigDecimal::zero() : $left;
        }

        return $returnable;
    }
}
