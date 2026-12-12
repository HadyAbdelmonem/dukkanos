<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Converts an ACCEPTED quotation into a
 * DRAFT sales invoice (F8.7, E8.10). Each
 * line is copied ONCE with the same
 * quantity + discount percent, and the
 * invoice discount amount is the
 * quotation's stored amount — nothing is
 * applied twice. A line with a negotiated
 * `unit_price_override` (or an amount
 * discount) carries that quoted price into
 * the draft; other lines re-price from the
 * current price list (the F8.1 rule). The
 * validity date bounds the window in which
 * the quoted prices are expected to hold.
 *
 * A quotation converts ONCE. The row is
 * locked for the conversion, so two
 * concurrent converts serialize and the
 * second is refused. The converted
 * invoice is a DRAFT — posting it runs
 * the normal F8.5 price and F8.6 credit
 * checks.
 *
 * @param  array{warehouse_id?: int|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null}  $data
 */
final class ConvertQuotationAction extends Action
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

        // A converted draft that arrives with no warehouse can never be posted:
        // posting refuses a null warehouse, and the invoice form is the only
        // screen that would fill it in. So the conversion takes the business's
        // first active sellable warehouse in the quoted branch, if set.
        if ($warehouseId === null) {
            $warehouseId = Warehouse::query()
                ->where('business_id', $businessId)
                ->where('status', Warehouse::STATUS_ACTIVE)
                ->where('warehouse_type', Warehouse::TYPE_SELLABLE)
                ->when($quotation->branch_id !== null, fn ($query) => $query->where('branch_id', $quotation->branch_id))
                ->orderBy('id')
                ->value('id');

            if ($warehouseId === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('sales.warehouse_required'),
                ]);
            }

            $warehouseId = (int) $warehouseId;
        }

        return DB::transaction(function () use ($business, $businessId, $quotation, $data, $actor, $warehouseId): SalesInvoice {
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

            if ($locked->converted_invoice_id !== null) {
                throw ValidationException::withMessages([
                    'quotation' => trans('sales.quotation_already_converted'),
                ]);
            }

            $locked->loadMissing(['lines']);

            $invoice = app(CreateSalesInvoiceAction::class)($business, [
                'customer_id' => (int) $locked->customer_id,
                'project_id' => $locked->project_id !== null ? (int) $locked->project_id : null,
                'warehouse_id' => $warehouseId,
                'branch_id' => $locked->branch_id !== null ? (int) $locked->branch_id : null,
                'salesperson_id' => $locked->salesperson_id !== null ? (int) $locked->salesperson_id : null,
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

            $locked->update(['converted_invoice_id' => $invoice->getKey()]);

            AuditLogger::record('sales.quotation_converted', $locked, [
                'document_number' => $locked->document_number,
                'invoice_id' => $invoice->getKey(),
                'invoice_number' => $invoice->document_number,
                'total_amount' => (string) $invoice->total_amount,
            ], $actor, $businessId);

            return $invoice;
        });
    }
}
