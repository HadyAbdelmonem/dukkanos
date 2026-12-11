<?php

declare(strict_types=1);

namespace App\Modules\Hr\Requests;

use App\Modules\Hr\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

final class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'national_id' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:128'],
            'hire_date' => ['nullable', 'date'],
            'salary' => ['required', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'in:'.Employee::STATUS_ACTIVE.','.Employee::STATUS_INACTIVE],
            'notes' => ['nullable', 'string'],
        ];
    }
}
