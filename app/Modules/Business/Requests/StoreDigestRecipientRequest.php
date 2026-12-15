<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\DigestRecipient;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Adding one digest recipient (F10.7): the user must be
 * an ACTIVE member of this business, must hold
 * `digest.view` (otherwise they could never receive
 * anything), and must not already have a recipient row
 * (one row per (business, user)).
 */
final class StoreDigestRecipientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'frequency' => ['required', 'string', 'in:'.implode(',', DigestRecipient::FREQUENCIES)],
            'weekday' => ['nullable', 'integer', 'min:0', 'max:6', 'required_if:frequency,weekly'],
            'time' => ['required', 'string', 'date_format:H:i'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $businessId = (int) $this->route('business');
            $userId = (int) $this->input('user_id');

            if ($userId === 0) {
                return;
            }

            $isMember = BusinessMember::query()
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->where('status', BusinessMember::STATUS_ACTIVE)
                ->exists();

            if (! $isMember) {
                $validator->errors()->add('user_id', trans('digest.recipient_not_member'));

                return;
            }

            $exists = DigestRecipient::query()
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->exists();

            if ($exists) {
                $validator->errors()->add('user_id', trans('digest.recipient_exists'));

                return;
            }

            $user = User::query()->find($userId);

            if ($user === null) {
                return;
            }

            $business = Business::query()->find($businessId);

            if ($business === null) {
                return;
            }

            if (! app(PermissionService::class)->userCan($user, $business, 'digest.view')) {
                $validator->errors()->add('user_id', trans('digest.recipient_no_permission'));
            }
        });
    }
}
