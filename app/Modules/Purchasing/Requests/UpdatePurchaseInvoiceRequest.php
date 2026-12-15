<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Requests;

use App\Modules\Fx\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'exchange_rate' => ['nullable', 'numeric', 'max:99999999999999', 'gt:0'],
            'freight_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'freight_allocation' => ['nullable', 'string', 'in:by_value,by_quantity'],
            'discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999', Rule::prohibitedIf(fn () => $this->filled('discount_type') || $this->filled('discount_value'))],
            'discount_type' => ['nullable', 'string', 'in:percent,amount', 'required_with:discount_value'],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'required_with:discount_type'],
            'invoice_adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
            'supplier_invoice_number' => ['nullable', 'string', 'max:64'],
            'supplier_invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'splits' => ['nullable', 'array'],
            'splits.*.payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'splits.*.cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'splits.*.amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'splits.*.external_reference' => ['nullable', 'string', 'max:128'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.discount_type' => ['nullable', 'string', 'in:percent,amount'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'lines.*.adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
        ];
    }
}
