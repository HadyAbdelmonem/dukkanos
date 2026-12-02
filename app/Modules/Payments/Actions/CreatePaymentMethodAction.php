<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Create a payment method (F5.5). The
 * default account and every allowed account
 * must belong to the business; when the
 * allowed list is non-empty the default
 * account must be one of them; every branch
 * id must be a branch of the business.
 *
 * @param  array{code: string, name_ar: string, name_en: string, icon?: string|null, color?: string|null, is_active?: bool, allowed_transaction_types?: array<int, string>|null, default_account_id?: int|null, requires_reference?: bool, requires_attachment?: bool, split_eligible?: bool, is_manual_entry?: bool, branch_ids?: array<int, int>|null}  $data
 * @param  array<int, int>  $allowedAccountIds
 */
final class CreatePaymentMethodAction extends Action
{
    protected function handle(mixed ...$args): PaymentMethod
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $allowedAccountIds, $actor] = $args;
        $businessId = (int) $business->getKey();

        if (PaymentMethod::query()->where('business_id', $businessId)->where('code', $data['code'])->exists()) {
            throw ValidationException::withMessages([
                'code' => trans('payment_methods.code_duplicate'),
            ]);
        }

        self::guardRouting($businessId, $data, $allowedAccountIds);

        $method = PaymentMethod::create([
            'business_id' => $businessId,
            'code' => $data['code'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'allowed_transaction_types' => $data['allowed_transaction_types'] ?? null,
            'default_account_id' => $data['default_account_id'] ?? null,
            'requires_reference' => $data['requires_reference'] ?? false,
            'requires_attachment' => $data['requires_attachment'] ?? false,
            'split_eligible' => $data['split_eligible'] ?? true,
            'is_manual_entry' => $data['is_manual_entry'] ?? false,
            'branch_ids' => $data['branch_ids'] ?? null,
        ]);

        $method->allowedAccounts()->sync($allowedAccountIds);

        AuditLogger::record('payment_method.created', $method, [
            'code' => $method->code,
        ], $actor, $businessId);

        return $method;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $allowedAccountIds
     */
    public static function guardRouting(int $businessId, array $data, array $allowedAccountIds): void
    {
        $defaultAccountId = $data['default_account_id'] ?? null;

        if ($defaultAccountId !== null && ! CashAccount::query()
            ->where('business_id', $businessId)
            ->where('id', $defaultAccountId)
            ->exists()) {
            throw ValidationException::withMessages([
                'default_account_id' => trans('payment_methods.default_account_foreign'),
            ]);
        }

        foreach ($allowedAccountIds as $accountId) {
            if (! CashAccount::query()
                ->where('business_id', $businessId)
                ->where('id', $accountId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'allowed_account_ids' => trans('payment_methods.allowed_account_foreign'),
                ]);
            }
        }

        if ($defaultAccountId !== null && $allowedAccountIds !== [] && ! in_array($defaultAccountId, $allowedAccountIds, true)) {
            throw ValidationException::withMessages([
                'default_account_id' => trans('payment_methods.default_account_not_allowed'),
            ]);
        }

        foreach ($data['branch_ids'] ?? [] as $branchId) {
            if (! Branch::query()
                ->where('business_id', $businessId)
                ->where('id', $branchId)
                ->exists()) {
                throw ValidationException::withMessages([
                    'branch_ids' => trans('payment_methods.branch_foreign'),
                ]);
            }
        }
    }
}
