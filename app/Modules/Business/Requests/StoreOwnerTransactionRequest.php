<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An owner transaction asks for the kind, the cash account, the
 * amount and the occurred date — never a computed leg or a
 * journal. The income account is required only for other income
 * (and must be a revenue account — the action refuses the sales
 * accounts server-side). Business scoping (the account belongs
 * to this business, is active and base-currency) is checked in
 * the action, like the customer/warehouse checks in the sales
 * requests.
 */
final class StoreOwnerTransactionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'in:other_income,owner_drawing,capital_injection'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'gl_account_id' => ['required_if:kind,other_income', 'nullable', 'integer', 'exists:chart_of_accounts,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'occurred_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
