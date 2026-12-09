<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Services\PurchaseInvoiceLineResolver;
use App\Modules\Purchasing\Services\PurchaseOrderStatusService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a draft receipt against a purchase
 * order (F7.3): goods in, invoice later.
 * The lines are the order's remaining-to-
 * receive quantities, resolved through the
 * F7.1 resolver (product / variant / unit
 * snapshot, duplicate-key refusal). The
 * cost is never taken from the client: a
 * receipt line's unit_cost is the order
 * line's unit_cost per BASE unit. A line
 * that exceeds the remaining-to-receive
 * quantity refuses.
 *
 * @param  array{notes?: string|null, receipt_date?: string|null, supplier_delivery_note_number?: string|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>}  $data
 */
final class CreatePurchaseReceiptAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseOrder $order */
        /** @var array{notes?: string|null, receipt_date?: string|null, supplier_delivery_note_number?: string|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>} $data */
        /** @var User $actor */
        [$business, $order, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'order' => trans('purchasing.order_foreign'),
            ]);
        }

        if (! $order->isConvertible()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_not_receivable'),
            ]);
        }

        if ($order->warehouse_id === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('purchasing.order_no_warehouse'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        $resolved = $this->resolver->resolve($business, array_map(
            fn (array $line): array => $line + ['unit_cost' => '0'],
            $data['lines'],
        ));

        $statusService = app(PurchaseOrderStatusService::class);
        $remaining = $statusService->remainingToReceiveByKey($order);

        $order->loadMissing('lines');

        $orderLines = [];

        foreach ($order->lines as $orderLine) {
            $orderLines[$orderLine->product_id.':'.($orderLine->variant_id ?? 0)] = $orderLine;
        }

        $receiptLines = [];

        foreach ($resolved as $line) {
            $key = $line['product']->getKey().':'.($line['variant_id'] ?? 0);
            $left = $remaining[$key] ?? BigDecimal::zero();

            if (BigDecimal::of($line['base_quantity'])->compareTo($left) > 0) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.receipt_exceeds_ordered'),
                ]);
            }

            $orderLine = $orderLines[$key] ?? null;

            if ($orderLine === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.receipt_not_ordered'),
                ]);
            }

            // The cost per BASE unit: the order
            // line's unit cost ÷ its factor.
            $factor = BigDecimal::of($orderLine->conversion_factor_snapshot);
            $unitCost = BigDecimal::of($orderLine->unit_cost)->dividedBy($factor, 4, RoundingMode::HalfUp);

            $receiptLines[] = [
                'product_id' => $line['product']->getKey(),
                'variant_id' => $line['variant_id'],
                'unit_id' => $line['unit_id'],
                'unit_quantity' => $line['unit_quantity'],
                'conversion_factor_snapshot' => $line['conversion_factor'],
                'base_quantity' => $line['base_quantity'],
                'unit_cost' => $unitCost->toScale(4)->__toString(),
            ];
        }

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, $order->branch_id !== null ? (int) $order->branch_id : null, 'purchase_receipt', 'PR-', 4,
        );

        return DB::transaction(function () use ($businessId, $order, $data, $actor, $receiptLines, $documentNumber): PurchaseReceipt {
            $receipt = PurchaseReceipt::create([
                'business_id' => $businessId,
                'purchase_invoice_id' => null,
                'purchase_order_id' => $order->getKey(),
                'warehouse_id' => $order->warehouse_id,
                'document_number' => $documentNumber,
                'status' => PurchaseReceipt::STATUS_DRAFT,
                'received_at' => now(),
                'receipt_date' => $data['receipt_date'] ?? null,
                'supplier_delivery_note_number' => $data['supplier_delivery_note_number'] ?? null,
                'created_by' => $actor->getKey(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($receiptLines as $line) {
                $receipt->lines()->create($line);
            }

            AuditLogger::record('purchasing.receipt_created', $receipt, [
                'document_number' => $documentNumber,
                'purchase_order_id' => $order->getKey(),
            ], $actor, $businessId);

            return $receipt;
        });
    }
}
