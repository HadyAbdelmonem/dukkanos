<?php

declare(strict_types=1);

namespace App\Modules\Hr\Requests;

use App\Modules\Hr\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A blank money or days field means zero here, not null: the
     * columns are NOT NULL with a default of zero, and the form sends
     * an empty input as null. Without this, creating an employee with
     * التأمينات left empty failed on the insert.
     */
    protected function prepareForValidation(): void
    {
        foreach (['insurance_amount', 'leave_days_per_year', 'leave_days_per_month'] as $field) {
            if (! $this->filled($field)) {
                $this->merge([$field => 0]);
            }
        }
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
            'end_date' => ['nullable', 'date', 'after_or_equal:hire_date'],
            'termination_reason' => ['nullable', 'string', 'max:255'],
            'gratuity_eligible' => ['nullable', 'boolean'],
            'salary' => ['required', 'numeric', 'min:0'],
            'insurance_amount' => ['nullable', 'numeric', 'min:0'],
            'leave_days_per_year' => ['nullable', 'integer', 'min:0', 'max:365'],
            'leave_days_per_month' => ['nullable', 'integer', 'min:0', 'max:31'],
            'status' => ['nullable', 'string', 'in:'.Employee::STATUS_ACTIVE.','.Employee::STATUS_INACTIVE],
            'notes' => ['nullable', 'string'],
        ];
    }
}
