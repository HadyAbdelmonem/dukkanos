<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates the exchange sale for a draft
 * sales return (F8.9, E8.15): a DRAFT
 * sales invoice for the same customer and
 * warehouse, priced by the F8.1 engine
 * through CreateSalesInvoiceAction. The
 * return links to it
 * (`exchange_invoice_id`); completing
 * the exchange posts both documents in
 * one transaction (CompleteExchangeAction).
 * A walk-in customer cannot exchange —
 * an exchange settles by offset, and a
 * walk-in has no credit balance to offset
 * against.
 *
 * @param  array{lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null}>, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null}  $data
 */
final class CreateExchangeSaleAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var array{lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, discount_percent?: string|null, is_tax_inclusive?: bool|null, cable_roll_id?: int|null}>, invoice_discount_percent?: string|null, invoice_discount_amount?: string|null, is_tax_inclusive?: bool, notes?: string|null, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null} $data */
        /** @var User $actor */
        [$business, $salesReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $salesReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_foreign'),
            ]);
        }

        if (! $salesReturn->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('sales.return_not_draft'),
            ]);
        }

        if ($salesReturn->exchange_invoice_id !== null) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_already_exchanged'),
            ]);
        }

        $customer = $salesReturn->customer;

        if ($customer === null || $customer->is_walk_in) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.exchange_walkin_refused'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $salesReturn, $data, $actor): SalesInvoice {
            $invoice = app(CreateSalesInvoiceAction::class)($business, [
                'customer_id' => (int) $salesReturn->customer_id,
                'warehouse_id' => (int) $salesReturn->warehouse_id,
                'branch_id' => $salesReturn->branch_id,
                'idempotency_key' => 'exchange-sale-'.$salesReturn->getKey(),
                'invoice_discount_percent' => $data['invoice_discount_percent'] ?? null,
                'invoice_discount_amount' => $data['invoice_discount_amount'] ?? null,
                'is_tax_inclusive' => $data['is_tax_inclusive'] ?? false,
                'notes' => $data['notes'] ?? null,
                'approval' => $data['approval'] ?? null,
                'lines' => $data['lines'],
            ], $actor);

            $salesReturn->update([
                'exchange_invoice_id' => $invoice->getKey(),
            ]);

            AuditLogger::record('sales.exchange_sale_created', $salesReturn, [
                'document_number' => $salesReturn->document_number,
                'invoice_number' => $invoice->document_number,
            ], $actor, $businessId);

            return $invoice;
        });
    }
}
