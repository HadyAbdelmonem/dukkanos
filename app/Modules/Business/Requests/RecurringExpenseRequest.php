<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A recurring expense template (F9.3, E9.6). Shared by create
 * and update: the validations are identical, and the action
 * layer re-checks business scoping (the category belongs to
 * this business and is an active expense account).
 */
final class RecurringExpenseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'gl_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'default_cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'tax_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'frequency' => ['required', 'in:weekly,monthly,yearly'],
            'interval' => ['nullable', 'integer', 'min:1'],
            'next_due_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:next_due_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
