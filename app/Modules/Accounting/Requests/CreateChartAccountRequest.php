<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use App\Modules\Accounting\Models\ChartOfAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateChartAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');

        return [
            'code' => [
                'required',
                'string',
                'regex:/^\d{4}$/',
                Rule::unique('chart_of_accounts', 'code')->where('business_id', $businessId),
            ],
            'name_ar' => ['required', 'string', 'max:128'],
            'name_en' => ['nullable', 'string', 'max:128'],
            'account_type' => ['required', 'string', Rule::in(ChartOfAccount::TYPES)],
            'normal_balance' => ['required', 'string', Rule::in(ChartOfAccount::NORMAL_BALANCES)],
            'parent_id' => ['nullable', 'integer', 'exists:chart_of_accounts,id'],
        ];
    }
}
