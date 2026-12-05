<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A pricing preview asks for quantities
 * and rates only — never a price, a tax
 * amount, or a total. Any such field in
 * the payload is not validated here and
 * is ignored by the service (E8.1).
 */
final class PreviewSalesPricingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'currency' => ['nullable', 'string', 'size:3'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'invoice_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'prohibits:invoice_discount_amount'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0', 'prohibits:invoice_discount_percent'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.is_tax_inclusive' => ['nullable', 'boolean'],
            'lines.*.use_last_price' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The business id comes from the route;
     * the service re-checks that every
     * product, customer, and variant belongs
     * to it.
     */
    public function businessId(): int
    {
        return (int) $this->route('business');
    }
}
