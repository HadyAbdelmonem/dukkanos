<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Issuing an advance asks for the employee, the cashbox, the
 * amount, the issue date and the repayment schedule — never a
 * computed leg or a journal. The action enforces cashbox-only,
 * the per-employee limit, and that the installments sum
 * exactly to the amount.
 */
final class IssueAdvanceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:users,id'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'issued_date' => ['required', 'date'],
            'installments' => ['required', 'array', 'min:1'],
            'installments.*.due_date' => ['required', 'date'],
            'installments.*.amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
