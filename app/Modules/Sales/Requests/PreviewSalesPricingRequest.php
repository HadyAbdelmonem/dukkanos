<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A pricing preview asks for quantities
 * and rates only — never a price, a tax
 * amount, or a total. Any such field in
 * the payload is not validated here and
 * is ignored by the service (E8.1). The
 * one exception is an explicit per-line
 * unit price (`unit_price_override`) —
 * the engine, not the client, still
 * computes every amount, and the
 * permission `sales.edit_price` is
 * enforced there.
 */
final class PreviewSalesPricingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'currency' => ['nullable', 'string', 'size:3'],
            'exchange_rate' => ['nullable', 'numeric', 'max:99999999999999', 'gt:0'],
            'payment_type' => ['nullable', 'string', Rule::in(SalesInvoice::PAYMENT_TYPES)],
            'paid_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'invoice_discount_type' => ['nullable', 'string', Rule::in(['percent', 'amount']), 'prohibits:invoice_discount_percent,invoice_discount_amount'],
            'invoice_adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
            'invoice_discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'required_with:invoice_discount_type', 'prohibits:invoice_discount_percent,invoice_discount_amount'],
            'invoice_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:1000', 'prohibits:invoice_discount_amount,invoice_discount_type,invoice_discount_value'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'prohibits:invoice_discount_percent,invoice_discount_type,invoice_discount_value'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'lines.*.discount_type' => ['nullable', 'string', Rule::in(['percent', 'amount'])],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
            'lines.*.unit_price_override' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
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
