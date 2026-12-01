<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a custom role (F2.4). The name must be unique inside this
 * business; every permission must exist in the catalog.
 */
final class CreateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // The route parameter is the raw id (no route-model binding
        // for module models — controllers resolve it themselves).
        $businessId = (int) $this->route('business');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->where('business_id', $businessId),
            ],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => [
                'string',
                Rule::in(array_keys(RoleTemplates::catalog())),
            ],
        ];
    }
}
