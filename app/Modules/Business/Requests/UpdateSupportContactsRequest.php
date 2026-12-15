<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Saves the support contact + accountant reviewer (F12.14).
 * Owner only (the controller enforces it); the fields live on
 * the support page because the pilot checklist consumes them.
 */
final class UpdateSupportContactsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'support_contact_name' => ['nullable', 'string', 'max:255'],
            'support_contact_phone' => ['nullable', 'string', 'max:50'],
            'accountant_reviewer' => ['nullable', 'string', 'max:255'],
        ];
    }
}
