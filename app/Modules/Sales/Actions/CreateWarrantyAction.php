<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\Warranty;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Creates a warranty card (F8.15) from a posted sales invoice line.
 * The customer and the product come from the line, never from the
 * client — the client sends only the line id, the serial/lot, the
 * coverage dates and the terms. A serial identifies one physical
 * unit: it must be unique per (business, product) when present.
 * The card posts no journal and moves no stock.
 *
 * @param  array{sales_invoice_line_id: int, serial_number?: string|null, lot_number?: string|null, coverage_start_date?: string|null, coverage_end_date?: string|null, terms?: string|null}  $data
 */
final class CreateWarrantyAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var array{sales_invoice_line_id: int, serial_number?: string|null, lot_number?: string|null, coverage_start_date?: string|null, coverage_end_date?: string|null, terms?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        // The lines carry no business_id of their own — the tenancy
        // lives on the invoice.
        $line = SalesInvoiceLine::query()
            ->with('invoice')
            ->find((int) $data['sales_invoice_line_id']);

        if ($line === null) {
            throw ValidationException::withMessages([
                'sales_invoice_line_id' => trans('warranty.line_not_found'),
            ]);
        }

        $invoice = $line->invoice;

        if ($invoice === null || (int) $invoice->business_id !== $businessId || ! $invoice->isPosted()) {
            throw ValidationException::withMessages([
                'sales_invoice_line_id' => trans('warranty.line_invoice_not_posted'),
            ]);
        }

        $serial = isset($data['serial_number']) && trim((string) $data['serial_number']) !== ''
            ? trim((string) $data['serial_number'])
            : null;

        if ($serial !== null) {
            $duplicate = Warranty::query()
                ->where('business_id', $businessId)
                ->where('product_id', (int) $line->product_id)
                ->where('serial_number', $serial)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'serial_number' => trans('warranty.serial_duplicate'),
                ]);
            }
        }

        $start = isset($data['coverage_start_date'])
            ? Carbon::parse($data['coverage_start_date'])->startOfDay()
            : ($invoice->posted_at !== null
                ? $invoice->posted_at->copy()->startOfDay()
                : Carbon::today());
        $end = isset($data['coverage_end_date'])
            ? Carbon::parse($data['coverage_end_date'])->startOfDay()
            : $start->copy()->addYear();

        if ($end->lessThan($start)) {
            throw ValidationException::withMessages([
                'coverage_end_date' => trans('warranty.end_before_start'),
            ]);
        }

        $warranty = Warranty::create([
            'business_id' => $businessId,
            'customer_id' => (int) $invoice->customer_id,
            'sales_invoice_id' => (int) $invoice->getKey(),
            'sales_invoice_line_id' => (int) $line->getKey(),
            'product_id' => (int) $line->product_id,
            'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
            'warranty_number' => app(DocumentNumberService::class)->next($businessId, $invoice->branch_id !== null ? (int) $invoice->branch_id : null, 'warranty', 'WRT-', 4),
            'serial_number' => $serial,
            'lot_number' => isset($data['lot_number']) && trim((string) $data['lot_number']) !== ''
                ? trim((string) $data['lot_number'])
                : null,
            'coverage_start_date' => $start->toDateString(),
            'coverage_end_date' => $end->toDateString(),
            'terms' => isset($data['terms']) && trim((string) $data['terms']) !== ''
                ? trim((string) $data['terms'])
                : null,
            'status' => Warranty::STATUS_ACTIVE,
            'created_by' => (int) $actor->getKey(),
        ]);

        AuditLogger::record('warranty.created', $warranty, [
            'warranty_number' => $warranty->warranty_number,
            'sales_invoice_id' => (int) $invoice->getKey(),
            'product_id' => (int) $line->product_id,
            'serial_number' => $serial,
        ], $actor, $businessId);

        return $warranty;
    }
}
