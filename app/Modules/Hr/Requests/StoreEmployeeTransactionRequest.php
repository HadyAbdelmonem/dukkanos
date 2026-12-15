<?php

declare(strict_types=1);

namespace App\Modules\Hr\Requests;

use App\Modules\Hr\Models\EmployeeTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreEmployeeTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // insurance and tax belong to a payroll run, never to a hand entry.
            'type' => ['required', Rule::in(EmployeeTransaction::MANUAL_TYPES)],
            'transaction_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'max:99999999999999', 'min:0.01'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
