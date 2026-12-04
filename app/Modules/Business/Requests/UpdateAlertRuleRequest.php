<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Support\AlertRuleRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Updating one alert rule (F10.5): the enabled toggle and
 * the rule's own thresholds. Threshold keys are exactly the
 * ones the registry defines for the rule (days / amount /
 * percent) — an unknown key is a 422, so a typo never
 * silently becomes a stored threshold the evaluator ignores.
 */
final class UpdateAlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $definition = AlertRuleRegistry::definition((string) $this->route('rule'));

        $allowed = $definition === null ? [] : array_keys($definition['thresholds']);

        $rules = [
            'enabled' => ['sometimes', 'boolean'],
            'thresholds' => ['sometimes', 'array'],
        ];

        foreach ($allowed as $key) {
            $rules['thresholds.'.$key] = ['sometimes', 'integer', 'min:0'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $definition = AlertRuleRegistry::definition((string) $this->route('rule'));

            if ($definition === null) {
                return;
            }

            $allowed = array_keys($definition['thresholds']);

            /** @var array<string, mixed>|null $thresholds */
            $thresholds = $this->input('thresholds');

            if (! is_array($thresholds)) {
                return;
            }

            foreach (array_keys($thresholds) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add('thresholds.'.$key, trans('alerts.unknown_threshold', ['key' => $key]));
                }
            }
        });
    }
}
