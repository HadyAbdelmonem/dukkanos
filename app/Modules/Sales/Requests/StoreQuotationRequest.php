<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A quotation asks for quantities and
 * rates — never a tax amount or a total.
 * The one price it may carry is an
 * explicit per-line `unit_price_override`
 * (negotiated price), gated by
 * `sales.edit_price` in the pricing
 * engine, mirroring the sales invoice. The
 * customer is required (an offer needs
 * someone to send it to) and the validity
 * date must not be in the past.
 */
final class StoreQuotationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            // The salesperson must exist as a
            // user; the business membership is
            // checked in the action (F2.4), like
            // the customer check.
            'salesperson_id' => ['nullable', 'integer', 'exists:users,id'],
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
            // Invoice discount as type + value (the rebuilt
            // invoice form's shape) XOR the legacy percent /
            // amount pair — never both together.
            'invoice_discount_type' => ['nullable', 'string', Rule::in(['percent', 'amount']), 'prohibits:invoice_discount_percent,invoice_discount_amount'],
            'invoice_discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'required_with:invoice_discount_type', 'prohibits:invoice_discount_percent,invoice_discount_amount'],
            'invoice_adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
            'invoice_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:1000', 'prohibits:invoice_discount_amount,invoice_discount_type,invoice_discount_value'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'prohibits:invoice_discount_percent,invoice_discount_type,invoice_discount_value'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'payment_terms' => ['nullable', 'string', 'max:1000'],
            'delivery_terms' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // F8.7 decision 10: the inline
            // manager approval (approver login
            // + reason). Present only when a
            // price violation needs one; the
            // action verifies it.
            'approval' => ['nullable', 'array'],
            'approval.approver_email' => ['required_with:approval', 'string', 'email', 'max:255'],
            'approval.approver_password' => ['required_with:approval', 'string', 'max:255'],
            'approval.reason' => ['required_with:approval', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'lines.*.unit_quantity' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'lines.*.discount_type' => ['nullable', 'string', Rule::in(['percent', 'amount'])],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
            // An explicit negotiated unit price; the pricing
            // engine enforces `sales.edit_price` for it.
            'lines.*.unit_price_override' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'lines.*.is_tax_inclusive' => ['nullable', 'boolean'],
        ];
    }
}
