<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Paying an expense names ONE explicit account and an amount. */
final class PayExpenseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
        ];
    }
}
