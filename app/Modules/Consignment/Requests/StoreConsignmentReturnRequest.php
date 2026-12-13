<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates an unsold return (F15.3). The permission check
 * lives in the controller (`consignment.manage`); this
 * request only validates the shape: a supplier, a
 * warehouse, and at least one line naming a lot with a
 * positive quantity.
 */
final class StoreConsignmentReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.consignment_receipt_line_id' => ['required', 'integer', 'exists:consignment_receipt_lines,id'],
            'lines.*.quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}
