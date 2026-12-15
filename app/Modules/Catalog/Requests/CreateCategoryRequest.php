<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Category creation input (F3.1). */
final class CreateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $businessId = (int) $this->route('business');

        // One name per level: the same Arabic name twice under the
        // same parent splits products and reports, so it is refused.
        // A category at the top level has a NULL parent, and a plain
        // `where('parent_id', null)` would never match, so the rule
        // says whereNull explicitly.
        $parentId = $this->input('parent_id');
        $unique = Rule::unique('categories', 'name_ar')
            ->where(fn ($query) => $query->where('business_id', $businessId));

        if ($parentId === null || $parentId === '') {
            $unique->whereNull('parent_id');
        } else {
            $unique->where('parent_id', (int) $parentId);
        }

        return [
            'name_ar' => ['required', 'string', 'max:255', $unique],
            'name_en' => ['nullable', 'string', 'max:255'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('business_id', $businessId),
            ],
        ];
    }
}
