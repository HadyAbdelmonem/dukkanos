<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Unit update input (F3.2). */
final class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');
        $unitId = (int) $this->route('unit');

        return [
            'name_ar' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('units', 'name_ar')->where('business_id', $businessId)->ignore($unitId),
            ],
            'name_en' => ['nullable', 'string', 'max:255'],
            'symbol' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('units', 'symbol')->where('business_id', $businessId)->ignore($unitId),
            ],
            'precision' => ['sometimes', 'integer', 'min:0', 'max:3'],
        ];
    }
}
