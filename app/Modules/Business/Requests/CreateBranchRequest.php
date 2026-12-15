<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Branch creation input (F2.3). */
final class CreateBranchRequest extends FormRequest
{
    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name_ar' => trans('business.name_ar'), 'name_en' => trans('business.name_en')];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
        ];
    }
}
