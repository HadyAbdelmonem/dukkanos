<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateSupplierRmaRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'customer_return_reference' => ['nullable', 'string', 'max:64'],
            'warranty_until' => ['nullable', 'date'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.purchase_invoice_line_id' => ['required', 'integer', 'exists:purchase_invoice_lines,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'lines.*.defect_description' => ['nullable', 'string', 'max:500'],
            'lines.*.serial_number' => ['nullable', 'string', 'max:128'],
        ];
    }
}
