<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A checkout asks for the payment splits
 * and the cash tendered — never a total.
 * Every split's destination `cash_account_id`
 * is required (E8.4): a split without one
 * is refused, never silently defaulted to
 * the cashbox. `cash_tendered` is the cash
 * the customer handed over; the change due
 * is computed server-side from it.
 */
final class CheckoutSalesInvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:128'],
            'splits' => ['nullable', 'array'],
            'splits.*.payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'splits.*.cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'splits.*.amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'splits.*.external_reference' => ['nullable', 'string', 'max:128'],
            'cash_tendered' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // F8.5: the inline manager approval
            // (approver login + reason). Present
            // only when a price violation needs
            // one; the action verifies it.
            'approval' => ['nullable', 'array'],
            'approval.approver_email' => ['required_with:approval', 'string', 'email', 'max:255'],
            'approval.approver_password' => ['required_with:approval', 'string', 'max:255'],
            'approval.reason' => ['required_with:approval', 'string', 'max:500'],
        ];
    }
}
