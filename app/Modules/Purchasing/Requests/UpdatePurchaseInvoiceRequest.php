<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Requests;

use App\Modules\Fx\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePurchaseInvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['sometimes', 'integer', 'exists:suppliers,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'currency' => ['sometimes', 'string', 'size:3', 'in:'.implode(',', Currencies::codes())],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'freight_amount' => ['nullable', 'numeric', 'min:0'],
            'freight_allocation' => ['nullable', 'string', 'in:by_value,by_quantity'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
