<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Unit creation input (F3.2). Precision is 0–3. */
final class CreateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');

        return [
            'name_ar' => [
                'required',
                'string',
                'max:255',
                Rule::unique('units', 'name_ar')->where('business_id', $businessId),
            ],
            'name_en' => ['nullable', 'string', 'max:255'],
            'symbol' => [
                'required',
                'string',
                'max:50',
                Rule::unique('units', 'symbol')->where('business_id', $businessId),
            ],
            'precision' => ['sometimes', 'integer', 'min:0', 'max:3'],
        ];
    }
}
