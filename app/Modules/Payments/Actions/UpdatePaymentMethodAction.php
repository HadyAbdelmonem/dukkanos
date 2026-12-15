<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\Audit\AuditLogger;

/**
 * Update a payment method (F5.5). The code
 * is immutable after creation — it is the
 * stable key the cash-account
 * `allowed_methods` and the payments engine
 * join on.
 *
 * @param  array{name_ar?: string, name_en?: string, icon?: string|null, color?: string|null, allowed_transaction_types?: array<int, string>|null, default_account_id?: int|null, requires_reference?: bool, requires_attachment?: bool, split_eligible?: bool, is_manual_entry?: bool, is_active?: bool, branch_ids?: array<int, int>|null}  $data
 * @param  array<int, int>|null  $allowedAccountIds
 */
final class UpdatePaymentMethodAction extends Action
{
    protected function handle(mixed ...$args): PaymentMethod
    {
        /** @var Business $business */
        /** @var PaymentMethod $method */
        /** @var User $actor */
        [$business, $method, $data, $allowedAccountIds, $actor] = $args;
        $businessId = (int) $business->getKey();

        $guardData = $data;
        $guardData['default_account_id'] = array_key_exists('default_account_id', $data)
            ? $data['default_account_id']
            : $method->default_account_id;

        CreatePaymentMethodAction::guardRouting($businessId, $guardData, $allowedAccountIds ?? $method->allowedAccounts()->pluck('cash_accounts.id')->all());

        $method->update([
            'name_ar' => $data['name_ar'] ?? $method->name_ar,
            'name_en' => $data['name_en'] ?? $method->name_en,
            'icon' => array_key_exists('icon', $data) ? $data['icon'] : $method->icon,
            'color' => array_key_exists('color', $data) ? $data['color'] : $method->color,
            'allowed_transaction_types' => array_key_exists('allowed_transaction_types', $data) ? $data['allowed_transaction_types'] : $method->allowed_transaction_types,
            'default_account_id' => array_key_exists('default_account_id', $data) ? $data['default_account_id'] : $method->default_account_id,
            'requires_reference' => $data['requires_reference'] ?? $method->requires_reference,
            'requires_attachment' => $data['requires_attachment'] ?? $method->requires_attachment,
            'split_eligible' => $data['split_eligible'] ?? $method->split_eligible,
            'is_manual_entry' => $data['is_manual_entry'] ?? $method->is_manual_entry,
            'is_active' => $data['is_active'] ?? $method->is_active,
            'branch_ids' => array_key_exists('branch_ids', $data) ? $data['branch_ids'] : $method->branch_ids,
        ]);

        if ($allowedAccountIds !== null) {
            $method->allowedAccounts()->sync($allowedAccountIds);
        }

        AuditLogger::record('payment_method.updated', $method, [], $actor, $businessId);

        return $method;
    }
}
