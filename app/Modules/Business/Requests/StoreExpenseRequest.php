<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An expense asks for the category (a GL expense account), the
 * incurred date, the total and the tax from the receipt — never
 * a computed net or a journal. Business scoping (the category
 * belongs to this business and is an active expense account)
 * is checked in the action, like the customer/warehouse checks
 * in the sales requests. The optional pay-now block pays the
 * expense in the same transaction as the accrual.
 */
final class StoreExpenseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'gl_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'total_amount' => ['required', 'numeric', 'gt:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'incurred_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'pay_now' => ['nullable', 'array'],
            'pay_now.cash_account_id' => ['required_with:pay_now', 'integer', 'exists:cash_accounts,id'],
            'pay_now.amount' => ['required_with:pay_now', 'numeric', 'gt:0'],
        ];
    }
}
