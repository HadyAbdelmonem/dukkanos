<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Converts an ACCEPTED quotation into a
 * DRAFT sales order (F8.8 — the F8.7
 * deferral). The order carries the
 * quotation's lines, quantities, discounts
 * and invoice discount amount. Negotiated
 * line prices carry over; other lines
 * re-price from the current price list
 * (the F8.1 rule, the same as the
 * conversion to invoice). A quotation
 * converts ONCE in total: `converted_
 * invoice_id` OR `converted_order_id` set
 * refuses either conversion. The converted
 * order is a draft — confirming it is the
 * commitment, and the posting guards run
 * at fulfillment, not here.
 *
 * @param  array{warehouse_id?: int|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null}  $data
 */
final class ConvertQuotationToOrderAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Quotation $quotation */
        /** @var array{warehouse_id?: int|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null} $data */
        /** @var User $actor */
        [$business, $quotation, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $warehouseId = ($data['warehouse_id'] ?? null) !== null ? (int) $data['warehouse_id'] : null;

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $businessId)
                ->find($warehouseId);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('sales.warehouse_foreign'),
                ]);
            }
        }

        return DB::transaction(function () use ($business, $businessId, $quotation, $data, $actor, $warehouseId): SalesOrder {
            /** @var Quotation $locked */
            $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if ((int) $locked->business_id !== $businessId) {
                throw ValidationException::withMessages([
                    'quotation' => trans('sales.quotation_foreign'),
                ]);
            }

            if (! $locked->isAccepted()) {
                throw ValidationException::withMessages([
                    'quotation' => trans('sales.quotation_not_accepted'),
                ]);
            }

            if ($locked->valid_until !== null
                && $locked->valid_until->isBefore(CarbonImmutable::today())
            ) {
                throw ValidationException::withMessages([
                    'quotation' => trans('sales.quotation_expired'),
                ]);
            }

            if ($locked->converted_invoice_id !== null || $locked->converted_order_id !== null) {
                throw ValidationException::withMessages([
                    'quotation' => trans('sales.quotation_already_converted'),
                ]);
            }

            $locked->loadMissing(['lines']);

            $order = app(CreateSalesOrderAction::class)($business, [
                'customer_id' => (int) $locked->customer_id,
                'warehouse_id' => $warehouseId,
                'branch_id' => $locked->branch_id !== null ? (int) $locked->branch_id : null,
                'salesperson_id' => $locked->salesperson_id !== null ? (int) $locked->salesperson_id : null,
                'quotation_id' => (int) $locked->getKey(),
                // Stored amounts are signed (negative = addition):
                // carry the direction and the unsigned magnitude.
                'invoice_discount_amount' => ltrim((string) $locked->discount_amount, '-'),
                'invoice_adjustment_direction' => (string) ($locked->invoice_adjustment_direction ?? 'discount'),
                'is_tax_inclusive' => (bool) $locked->is_tax_inclusive,
                'notes' => $locked->notes,
                'approval' => $data['approval'] ?? null,
                'lines' => $locked->lines->map(fn ($line): array => [
                    'product_id' => (int) $line->product_id,
                    'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                    'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                    'unit_quantity' => (string) $line->unit_quantity,
                    'discount_percent' => (string) $line->discount_percent,
                    // Carry the negotiated price + discount mode:
                    // an amount discount replays its stored amount,
                    // an override replays the quoted unit price.
                    // Lines without either keep re-pricing from
                    // the current list.
                    'discount_type' => $line->discount_type === 'amount' ? 'amount' : 'percent',
                    'discount_amount' => $line->discount_type === 'amount' ? ltrim((string) $line->discount_amount, '-') : null,
                    'adjustment_direction' => (string) ($line->adjustment_direction ?? 'discount'),
                    'unit_price_override' => $line->unit_price_override !== null ? (string) $line->unit_price_override : null,
                    'is_tax_inclusive' => (bool) $line->is_tax_inclusive,
                ])->all(),
            ], $actor);

            $locked->update(['converted_order_id' => $order->getKey()]);

            AuditLogger::record('sales.quotation_converted_to_order', $locked, [
                'document_number' => $locked->document_number,
                'order_id' => $order->getKey(),
                'order_number' => $order->document_number,
                'total_amount' => (string) $order->total_amount,
            ], $actor, $businessId);

            return $order;
        });
    }
}
