<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Update a role (F2.4). The name is unique inside this business
 * (ignoring this role); permissions must exist in the catalog.
 * Renaming a template is refused in the Action, not here.
 */
final class UpdateRoleRequest extends FormRequest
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
        // The route parameters are raw ids (no route-model binding
        // for module models — controllers resolve them themselves).
        $businessId = (int) $this->route('business');
        $roleId = (int) $this->route('role');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')
                    ->where('business_id', $businessId)
                    ->ignore($roleId),
            ],
            'permissions' => ['sometimes', 'required', 'array', 'min:1'],
            'permissions.*' => [
                'string',
                Rule::in(array_keys(RoleTemplates::catalog())),
            ],
        ];
    }
}
