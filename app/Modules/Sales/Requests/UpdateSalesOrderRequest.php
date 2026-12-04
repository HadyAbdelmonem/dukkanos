<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A draft order is edited the same way it
 * is created (quantities and rates only).
 * The action refuses anything that is not
 * a draft.
 */
final class UpdateSalesOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'salesperson_id' => ['nullable', 'integer', 'exists:users,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'invoice_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'prohibits:invoice_discount_amount'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0', 'prohibits:invoice_discount_percent'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'approval' => ['nullable', 'array'],
            'approval.approver_email' => ['required_with:approval', 'string', 'email', 'max:255'],
            'approval.approver_password' => ['required_with:approval', 'string', 'max:255'],
            'approval.reason' => ['required_with:approval', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.is_tax_inclusive' => ['nullable', 'boolean'],
        ];
    }
}
