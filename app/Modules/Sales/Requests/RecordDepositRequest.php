<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A deposit is money in: the receiving
 * account and the payment method are
 * explicit, the amount is positive. The
 * action records it as an F5.6 receipt
 * with no allocations (a customer
 * advance).
 */
final class RecordDepositRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }
}
