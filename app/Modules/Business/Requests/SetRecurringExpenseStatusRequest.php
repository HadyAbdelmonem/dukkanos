<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Pausing or resuming a recurring expense template. */
final class SetRecurringExpenseStatusRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:active,paused'],
        ];
    }
}
