<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use App\Modules\Accounting\Support\SystemAccountRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetAccountMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'system_role' => ['required', 'string', Rule::in(SystemAccountRole::keys())],
            'gl_account_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // The role travels in the URL; merge it into
        // the validated data so the controller gets
        // one array.
        $this->merge(['system_role' => $this->route('role')]);
    }
}
