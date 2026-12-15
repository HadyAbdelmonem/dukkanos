<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Price-list update input (F3.3). */
final class UpdatePriceListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');
        $listId = (int) $this->route('priceList');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('price_lists', 'name')->where('business_id', $businessId)->ignore($listId),
            ],
            'status' => ['sometimes', 'string', Rule::in(['active', 'archived'])],
        ];
    }
}
