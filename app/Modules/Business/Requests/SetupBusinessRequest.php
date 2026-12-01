<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Wizard step 1 (F2.8): the business itself. Same rules as
 * CreateBusinessRequest (F2.3) — the wizard must not accept
 * anything the normal create page would refuse.
 */
final class SetupBusinessRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'activity_preset' => ['required', 'string', Rule::in(Business::ACTIVITY_PRESETS)],
        ];
    }
}
