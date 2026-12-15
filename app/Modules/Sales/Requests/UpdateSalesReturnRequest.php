<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A draft return can change its
 * disposition, its reason, its quarantine
 * warehouse and its full line set (the
 * lines are rebuilt wholesale). The
 * invoice and the customer are fixed at
 * creation.
 */
final class UpdateSalesReturnRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'disposition' => ['nullable', 'string', 'in:restock,damaged,quarantine'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'quarantine_warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['nullable', 'array', 'min:1'],
            'lines.*.sales_invoice_line_id' => ['nullable', 'integer', 'exists:sales_invoice_lines,id'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}
