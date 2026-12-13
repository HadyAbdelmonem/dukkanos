<?php

declare(strict_types=1);

namespace App\Modules\Platform\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Suspend-shop input (Phase 17, F17.5): a reason is mandatory. */
final class SuspendShopRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
