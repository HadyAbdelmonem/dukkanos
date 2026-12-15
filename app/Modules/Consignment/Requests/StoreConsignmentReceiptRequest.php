<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a consignment receipt (F15.3). The permission
 * check lives in the controller (`consignment.manage`);
 * this request only validates the shape: a supplier, a
 * warehouse, and at least one line with a product, a
 * positive quantity and a non-negative agreed cost.
 */
final class StoreConsignmentReceiptRequest extends FormRequest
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
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'lines.*.agreed_unit_cost' => ['required', 'numeric', 'max:99999999999999', 'gte:0'],
        ];
    }
}
