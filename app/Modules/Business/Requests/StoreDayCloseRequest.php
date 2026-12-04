<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Creating (or refreshing) a day close asks only for the date.
 * The "not in the future" rule lives in the service, where the
 * business timezone is known (F9.8, D3).
 */
final class StoreDayCloseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
