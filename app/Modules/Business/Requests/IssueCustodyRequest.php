<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Issuing a custody asks for the employee, the source cash
 * account, the amount, the issue date and the purpose — never
 * a computed leg or a journal. The action checks membership,
 * the account type/currency, the per-employee limit and the
 * date.
 */
final class IssueCustodyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:users,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'issued_date' => ['required', 'date'],
            'purpose' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
