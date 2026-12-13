<?php

declare(strict_types=1);

namespace App\Modules\Platform\Requests;

use App\Modules\Platform\Support\Subdomain;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rename-shop-address input (Phase 18, F18.7). Format and the
 * reserved list are validated here; availability (taken, or a
 * live redirect of another shop) is the action's server-side
 * check so create and rename share one rule.
 */
final class RenameShopSubdomainRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('subdomain'))) {
            $this->merge(['subdomain' => strtolower(trim($this->input('subdomain')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subdomain' => [
                'required',
                'string',
                'regex:'.Subdomain::PATTERN,
                Rule::notIn(Subdomain::RESERVED),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'subdomain.regex' => trans('platform.subdomain_invalid'),
            'subdomain.not_in' => trans('platform.subdomain_reserved'),
        ];
    }
}
