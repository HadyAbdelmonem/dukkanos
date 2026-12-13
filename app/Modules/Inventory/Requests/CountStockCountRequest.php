<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CountStockCountRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'counts' => ['required', 'array'],
            'counts.*' => ['required', 'numeric', 'max:99999999999999', 'gte:0'],
        ];
    }
}
