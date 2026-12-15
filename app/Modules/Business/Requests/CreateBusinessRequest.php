<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Business creation input (F2.3). */
final class CreateBusinessRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'activity_preset' => ['required', 'string', Rule::in(Business::ACTIVITY_PRESETS)],
            'is_sandbox' => ['sometimes', 'boolean'],
        ];
    }
}
