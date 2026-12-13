<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Create a cash account (F5.4). The branch
 * must belong to the business; every assigned
 * user must be a member of the business.
 * The masked identifier stores a suffix or
 * a masked value only — a full card number
 * (13–19 consecutive digits) is refused.
 *
 * @param  array{name_ar: string, name_en: string, type: string, branch_id?: int|null, currency?: string, status?: string, masked_identifier?: string|null, opening_balance?: string, opening_date?: string|null, reconciliation_policy?: string, overdraft_allowed?: bool, allowed_methods?: array<int, string>|null}  $data
 * @param  array<int, int>  $assignedUserIds
 */
final class CreateCashAccountAction extends Action
{
    protected function handle(mixed ...$args): CashAccount
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $assignedUserIds, $actor] = $args;
        $businessId = (int) $business->getKey();

        self::guardScope($businessId, $data, $assignedUserIds);
        self::guardDistinctNames($business, $data);

        $account = CashAccount::create([
            'business_id' => $businessId,
            'branch_id' => $data['branch_id'] ?? null,
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'type' => $data['type'],
            'currency' => $data['currency'] ?? $business->base_currency,
            'status' => $data['status'] ?? CashAccount::STATUS_ACTIVE,
            'masked_identifier' => $data['masked_identifier'] ?? null,
            'opening_balance' => $data['opening_balance'] ?? '0.0000',
            'opening_date' => $data['opening_date'] ?? null,
            'reconciliation_policy' => $data['reconciliation_policy'] ?? CashAccount::RECONCILIATION_NONE,
            'overdraft_allowed' => $data['overdraft_allowed'] ?? false,
            'allowed_methods' => $data['allowed_methods'] ?? null,
        ]);

        $account->assignedUsers()->sync($assignedUserIds);

        AuditLogger::record('cash_account.created', $account, [
            'type' => $account->type,
            'status' => $account->status,
        ], $actor, $businessId);

        return $account;
    }

    /** @param array<string, mixed> $data */
    public static function guardDistinctNames(Business $business, array $data, ?CashAccount $existing = null): void
    {
        // Serialize the name check and write per business. A masked identifier
        // can be a suffix shared by two accounts and is not a unique ID.
        Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

        $errors = [];
        foreach (['name_ar', 'name_en'] as $field) {
            if (! isset($data[$field]) || ($existing !== null && $data[$field] === $existing->{$field})) {
                continue;
            }

            $duplicate = CashAccount::query()->where('business_id', $business->getKey())
                ->whereRaw("LOWER(TRIM({$field})) = ?", [mb_strtolower(trim($data[$field]))])
                ->when($existing !== null, fn ($query) => $query->whereKeyNot($existing->getKey()))
                ->exists();
            if ($duplicate) {
                $errors[$field] = trans('cash_accounts.duplicate_name');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $assignedUserIds
     */
    public static function guardScope(int $businessId, array $data, array $assignedUserIds): void
    {
        if (($data['branch_id'] ?? null) !== null && ! Branch::query()
            ->where('business_id', $businessId)
            ->where('id', $data['branch_id'])
            ->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('cash_accounts.branch_foreign'),
            ]);
        }

        foreach ($assignedUserIds as $userId) {
            if (! BusinessMember::query()
                ->where('business_id', $businessId)
                ->where('user_id', $userId)
                ->where('status', BusinessMember::STATUS_ACTIVE)
                ->exists()) {
                throw ValidationException::withMessages([
                    'assigned_user_ids' => trans('cash_accounts.assigned_user_foreign'),
                ]);
            }
        }

        foreach ($data['allowed_methods'] ?? [] as $methodCode) {
            if (! PaymentMethod::query()
                ->where('business_id', $businessId)
                ->where('code', $methodCode)
                ->exists()) {
                throw ValidationException::withMessages([
                    'allowed_methods' => trans('cash_accounts.allowed_method_unknown'),
                ]);
            }
        }

        $masked = $data['masked_identifier'] ?? null;

        if ($masked !== null && preg_match('/\d{13,19}/', $masked) === 1) {
            throw ValidationException::withMessages([
                'masked_identifier' => trans('cash_accounts.masked_identifier_full_number'),
            ]);
        }
    }
}
