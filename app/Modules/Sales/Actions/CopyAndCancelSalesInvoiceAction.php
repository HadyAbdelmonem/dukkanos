<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Copy & cancel" (F8.10): the correction
 * flow for a posted invoice that is wrong in
 * full. In ONE transaction it creates a new
 * DRAFT invoice copying the original's
 * customer, branch, warehouse, salesperson,
 * notes, invoice discount and lines, then
 * cancels the original through
 * CancelSalesInvoiceAction. The copy is a
 * fresh draft — pricing re-runs from the
 * current list when it is posted, so the
 * copy is a new quote, not a clone of stale
 * amounts. If the copy fails (e.g. the
 * re-priced lines violate the F8.5 floor),
 * nothing is cancelled: the cancel runs
 * last and its refusal rolls the copy back.
 * The copy gets a NEW document number.
 *
 * @param  array{reason?: string}  $data
 * @return array{copy: SalesInvoice, cancelled: SalesInvoice}
 */
final class CopyAndCancelSalesInvoiceAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesInvoice $invoice */
        /** @var array{reason?: string} $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $invoice->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.invoice_foreign'),
            ]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => trans('sales.cancel_reason_required'),
            ]);
        }

        return DB::transaction(function () use ($business, $invoice, $reason, $actor, $businessId): array {
            $lines = $invoice->lines()->orderBy('id')->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.lines_empty'),
                ]);
            }

            $copyLines = $lines->map(fn ($line): array => [
                'product_id' => (int) $line->product_id,
                'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                'unit_quantity' => (string) $line->unit_quantity,
                'discount_percent' => (string) $line->discount_percent,
                'is_tax_inclusive' => (bool) $line->is_tax_inclusive,
            ])->all();

            $copy = app(CreateSalesInvoiceAction::class)($business, [
                'customer_id' => (int) $invoice->customer_id,
                'warehouse_id' => $invoice->warehouse_id !== null ? (int) $invoice->warehouse_id : null,
                'branch_id' => $invoice->branch_id !== null ? (int) $invoice->branch_id : null,
                'salesperson_id' => $invoice->salesperson_id !== null ? (int) $invoice->salesperson_id : null,
                'idempotency_key' => Str::uuid()->toString(),
                'invoice_discount_amount' => (string) $invoice->discount_amount,
                'is_tax_inclusive' => (bool) $invoice->is_tax_inclusive,
                'notes' => $invoice->notes,
                'lines' => $copyLines,
            ], $actor);

            $copy->update(['copied_from_invoice_id' => $invoice->getKey()]);

            $cancelled = app(CancelSalesInvoiceAction::class)($business, $invoice, [
                'reason' => $reason,
            ], $actor);

            AuditLogger::record('sales.invoice_copied_cancelled', $cancelled, [
                'document_number' => $invoice->document_number,
                'copy_document_number' => $copy->document_number,
                'copy_invoice_id' => $copy->getKey(),
                'cancel_reason' => $reason,
            ], $actor, $businessId);

            return ['copy' => $copy, 'cancelled' => $cancelled];
        });
    }
}
