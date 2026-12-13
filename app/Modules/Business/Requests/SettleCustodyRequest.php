<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Settling a custody receipt asks for the expense category,
 * the amount, a description, the receipt number and the date
 * — never a computed leg. The optional receipt photo is
 * attached to the settlement row by the action.
 */
final class SettleCustodyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'gl_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'description' => ['required', 'string', 'max:500'],
            'receipt_number' => ['nullable', 'string', 'max:64'],
            'settled_at' => ['required', 'date'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf'],
        ];
    }
}
