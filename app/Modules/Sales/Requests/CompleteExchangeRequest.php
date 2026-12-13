<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Completing an exchange collects the net
 * due (the new sale minus the return) in
 * splits. The splits must sum to exactly
 * the net due — an exchange has no change
 * due. The action recomputes the net from
 * the server, so a forged split total is
 * refused.
 */
final class CompleteExchangeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:64'],
            'splits' => ['nullable', 'array'],
            'splits.*.payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'splits.*.cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'splits.*.amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'splits.*.external_reference' => ['nullable', 'string', 'max:255'],
            'approval' => ['nullable', 'array'],
            'approval.approver_email' => ['required_with:approval', 'string', 'email', 'max:255'],
            'approval.approver_password' => ['required_with:approval', 'string', 'max:255'],
            'approval.reason' => ['required_with:approval', 'string', 'max:500'],
        ];
    }
}
