<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use App\Modules\Sales\Models\SalesInvoice;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Updating a draft replaces its lines —
 * the same shape as the store request.
 */
final class UpdateSalesInvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            // The salesperson must exist as a
            // user; the business membership is
            // checked in the action (F2.4), like
            // the customer/warehouse checks.
            'salesperson_id' => ['nullable', 'integer', 'exists:users,id'],
            'currency' => ['nullable', 'string', 'size:3'],
            'exchange_rate' => ['nullable', 'numeric', 'max:99999999999999', 'gt:0'],
            'payment_type' => ['nullable', 'string', Rule::in(SalesInvoice::PAYMENT_TYPES)],
            'paid_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->input('payment_type') === SalesInvoice::PAYMENT_PARTIAL && ((float) $value) <= 0) {
                    $fail(trans('sales.paid_amount_positive'));
                }
            }],
            // Same one-submit post as the store
            // request: `post` posts/checks out the
            // updated draft; the split destination
            // is required then for cash / partial.
            'submit_action' => ['nullable', 'string', Rule::in(['draft', 'post'])],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id', Rule::requiredIf(fn (): bool => $this->input('submit_action') === 'post' && empty($this->input('splits')) && in_array($this->input('payment_type', SalesInvoice::PAYMENT_CASH), [SalesInvoice::PAYMENT_CASH, SalesInvoice::PAYMENT_PARTIAL], true))],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id', Rule::requiredIf(fn (): bool => $this->input('submit_action') === 'post' && empty($this->input('splits')) && in_array($this->input('payment_type', SalesInvoice::PAYMENT_CASH), [SalesInvoice::PAYMENT_CASH, SalesInvoice::PAYMENT_PARTIAL], true))],
            'splits' => ['nullable', 'array'],
            'splits.*.payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'splits.*.cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'splits.*.amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'splits.*.external_reference' => ['nullable', 'string', 'max:128'],
            'invoice_discount_type' => ['nullable', 'string', Rule::in(['percent', 'amount']), 'prohibits:invoice_discount_percent,invoice_discount_amount'],
            'invoice_adjustment_direction' => ['nullable', 'string', Rule::in(['discount', 'addition'])],
            'invoice_discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'required_with:invoice_discount_type', 'prohibits:invoice_discount_percent,invoice_discount_amount'],
            'invoice_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:1000', 'prohibits:invoice_discount_amount,invoice_discount_type,invoice_discount_value'],
            'invoice_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999', 'prohibits:invoice_discount_percent,invoice_discount_type,invoice_discount_value'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // F8.5: the inline manager approval
            // (approver login + reason). Present
            // only when a price violation needs
            // one; the action verifies it.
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
            'lines.*.unit_price_override' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'lines.*.is_tax_inclusive' => ['nullable', 'boolean'],
            'lines.*.use_last_price' => ['nullable', 'boolean'],
            'lines.*.cable_roll_id' => ['nullable', 'integer', 'exists:cable_rolls,id'],
        ];
    }
}
