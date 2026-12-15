<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Returning custody asks only for the amount and the return
 * date — the money goes back into the account it came from,
 * so no account is chosen. The action caps the amount at the
 * custody's remaining balance.
 */
final class ReturnCustodyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'returned_at' => ['nullable', 'date'],
        ];
    }
}
