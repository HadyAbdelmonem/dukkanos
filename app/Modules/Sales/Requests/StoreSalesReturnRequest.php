<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A return asks for quantities only —
 * never a value, a cost, a tax amount, or
 * a total. Any such field in the payload
 * is not validated here and is ignored by
 * the actions (E8.1). The invoice is
 * optional (a no-invoice return); the
 * customer is required.
 */
final class StoreSalesReturnRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales_invoice_id' => ['nullable', 'integer', 'exists:sales_invoices,id'],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quarantine_warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'disposition' => ['required', 'string', 'in:restock,damaged,quarantine'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sales_invoice_line_id' => ['nullable', 'integer', 'exists:sales_invoice_lines,id'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}
