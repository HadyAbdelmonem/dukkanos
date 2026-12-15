<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Wizard step 4 (F2.8): the intended names of the first
 * warehouse and the first cashbox. Both are required — the
 * wizard is not complete without them — and are stored as
 * business settings (migration 000018) until F6 / Phase 5
 * seed the real records from them.
 */
final class SetupFinishRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'first_warehouse_name' => ['required', 'string', 'max:255'],
            'first_cashbox_name' => ['required', 'string', 'max:255'],
        ];
    }
}
