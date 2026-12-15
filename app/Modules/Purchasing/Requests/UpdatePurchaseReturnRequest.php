<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Requests;

use App\Modules\Purchasing\Models\PurchaseReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePurchaseReturnRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'disposition' => ['sometimes', 'string', Rule::in(PurchaseReturn::DISPOSITIONS)],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'quarantine_warehouse_id' => ['sometimes', 'nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.purchase_invoice_line_id' => ['nullable', 'integer', 'exists:purchase_invoice_lines,id'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}
