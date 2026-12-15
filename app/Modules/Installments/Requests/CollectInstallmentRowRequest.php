<?php

declare(strict_types=1);

namespace App\Modules\Installments\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Collects one installment row (Parties/Finance Batch A): the
 * amount (defaulting in the UI to the row's remaining
 * outstanding; partial collection is allowed), one payment
 * method and one cash account. The permission check lives in
 * the controller (`installments.manage`, like the early
 * settlement); the bounds live in the action.
 */
final class CollectInstallmentRowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
        ];
    }
}
