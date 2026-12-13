<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A collection payment (Parties/Finance Batch A): the
 * customer, the entered amount, one payment method + cash
 * account, and the per-invoice allocation shares (the UI
 * defaults them oldest-invoice-first). The permission check
 * lives in the controller (`collections.manage`); the bounds
 * live in the action and the payment engine.
 */
final class StoreCollectionPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.sales_invoice_id' => ['required', 'integer', 'exists:sales_invoices,id'],
            'allocations.*.amount' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
