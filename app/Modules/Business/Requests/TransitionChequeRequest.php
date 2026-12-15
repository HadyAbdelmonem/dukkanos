<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A cheque transition asks for what that transition needs: the
 * deposit account for a deposit, the supplier (+ allocations)
 * for an endorsement, an optional fee for a bounce, and a
 * reason for the transitions that undo a posting (bounce,
 * return, cancel). The current-status guard lives in the
 * action — a duplicate or out-of-order transition is refused
 * there, not by the shape of this request.
 */
final class TransitionChequeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'deposit_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'allocations' => ['nullable', 'array'],
            'allocations.*.invoice_id' => ['required_with:allocations', 'integer'],
            'allocations.*.amount' => ['required_with:allocations', 'numeric', 'max:99999999999999', 'gt:0'],
            'fee_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
