<?php

declare(strict_types=1);

namespace App\Modules\Hr\Requests;

use App\Modules\Hr\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        foreach (['phone', 'national_id'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $normalized = trim(strtr($value, [
                    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                ]));
                $this->merge([$field => $normalized === '' ? null : $normalized]);
            }
        }

        foreach (['insurance_amount', 'leave_days_per_year', 'leave_days_per_month'] as $field) {
            if (! $this->filled($field)) {
                $this->merge([$field => 0]);
            }
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'phone.regex' => trans('hr.phone_format'),
            'national_id.digits' => trans('hr.national_id_format'),
            'national_id.unique' => trans('hr.national_id_taken'),
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^\+?(?:[ ()-]*[0-9]){7,15}[ )-]*$/D'],
            'national_id' => [
                'nullable', 'string', 'digits:14',
                Rule::unique('employees', 'national_id')
                    ->where('business_id', (int) $this->route('business'))
                    ->ignore($this->route('employee') !== null ? (int) $this->route('employee') : null),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'job_title' => ['nullable', 'string', 'max:128'],
            'hire_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:hire_date'],
            'termination_reason' => ['nullable', 'string', 'max:255'],
            'gratuity_eligible' => ['nullable', 'boolean'],
            'salary' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'insurance_amount' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'leave_days_per_year' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'leave_days_per_month' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'salary_cycle' => ['nullable', 'string', Rule::in(Employee::CYCLES)],
            'status' => ['nullable', 'string', 'in:'.Employee::STATUS_ACTIVE.','.Employee::STATUS_INACTIVE],
            'notes' => ['nullable', 'string'],
        ];
    }
}
