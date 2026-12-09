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
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a DRAFT receipt (F7.3): the
 * notes and the full line set (replaced
 * wholesale — the F7.1 invoice update
 * rule). The cost is recomputed from the
 * order line, never trusted from the
 * client; a line that exceeds the
 * remaining-to-receive quantity refuses.
 * Draft receipts do not consume the
 * remaining (only posted ones do), so the
 * cap is the remaining as it stands.
 *
 * @param  array{notes?: string|null, receipt_date?: string|null, supplier_delivery_note_number?: string|null, lines?: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>}  $data
 */
final class UpdatePurchaseReceiptAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseReceipt $receipt */
        /** @var array{notes?: string|null, receipt_date?: string|null, supplier_delivery_note_number?: string|null, lines?: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string}>} $data */
        /** @var User $actor */
        [$business, $receipt, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $receipt->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.receipt_not_draft'),
            ]);
        }

        $order = $receipt->purchase_order_id !== null
            ? PurchaseOrder::query()->where('business_id', $businessId)->find($receipt->purchase_order_id)
            : null;

        $resolved = null;
        $receiptLines = null;

        if (array_key_exists('lines', $data)) {
            if ($data['lines'] === []) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.lines_empty'),
                ]);
            }

            if ($order === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.order_foreign'),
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
        }

        return DB::transaction(function () use ($receipt, $data, $actor, $businessId, $receiptLines): PurchaseReceipt {
            $receipt->update([
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $receipt->notes,
                'receipt_date' => array_key_exists('receipt_date', $data) ? $data['receipt_date'] : $receipt->receipt_date,
                'supplier_delivery_note_number' => array_key_exists('supplier_delivery_note_number', $data) ? $data['supplier_delivery_note_number'] : $receipt->supplier_delivery_note_number,
            ]);

            if ($receiptLines !== null) {
                $receipt->lines()->delete();

                foreach ($receiptLines as $line) {
                    $receipt->lines()->create($line);
                }
            }

            AuditLogger::record('purchasing.receipt_updated', $receipt, [
                'document_number' => $receipt->document_number,
            ], $actor, $businessId);

            return $receipt->fresh();
        });
    }
}
