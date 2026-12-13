<?php

declare(strict_types=1);

namespace App\Modules\Payments\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an internal-transfer creation
 * (F5.8). The deeper rules (same account,
 * frozen account, currency match, amount
 * positivity) live in the action, which
 * owns the business rules.
 */
final class StoreInternalTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'fee_amount' => ['nullable', 'numeric', 'max:99999999999999', 'gte:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'in_transit' => ['nullable', 'boolean'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'transfer_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
