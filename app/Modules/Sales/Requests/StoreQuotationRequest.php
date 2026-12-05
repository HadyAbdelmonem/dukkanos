<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A quotation asks for quantities and
 * rates only — never a price, a tax
 * amount, or a total. Any such field in
 * the payload is not validated here and
 * is ignored by the actions (E8.1). The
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
            'invoice_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'prohibits:invoice_discount_amount'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0', 'prohibits:invoice_discount_percent'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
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
            'lines.*.unit_quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.is_tax_inclusive' => ['nullable', 'boolean'],
        ];
    }
}
