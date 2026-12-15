<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Business update input (F2.3). */
final class UpdateBusinessRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'activity_preset' => ['sometimes', 'string', Rule::in(Business::ACTIVITY_PRESETS)],
        ];
    }
}
