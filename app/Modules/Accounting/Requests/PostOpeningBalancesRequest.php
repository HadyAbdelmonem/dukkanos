<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PostOpeningBalancesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'posted_at' => ['required', 'date'],
            'balances' => ['required', 'array'],
            'balances.cash' => ['nullable', 'numeric', 'min:0'],
            'balances.bank' => ['nullable', 'numeric', 'min:0'],
            'balances.e_wallet' => ['nullable', 'numeric', 'min:0'],
            'balances.receivables' => ['nullable', 'numeric', 'min:0'],
            'balances.inventory' => ['nullable', 'numeric', 'min:0'],
            'balances.payables' => ['nullable', 'numeric', 'min:0'],
            'other_lines' => ['nullable', 'array'],
            'other_lines.*.gl_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'other_lines.*.side' => ['required', 'string', 'in:debit,credit'],
            'other_lines.*.amount' => ['required', 'numeric', 'min:0'],
        ];
    }
}
