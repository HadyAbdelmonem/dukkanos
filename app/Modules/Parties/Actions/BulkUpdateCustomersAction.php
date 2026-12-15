<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Bulk edit customers (F12.8). Applies only the provided scalar fields
 * to a list of ACTIVE customers of the business — group, credit limit,
 * payment terms, status (active|blocked only, never archived via bulk).
 * Name and phone are deliberately NOT bulk-editable: they need the
 * per-customer uniqueness checks. One audit row per customer.
 */
final class BulkUpdateCustomersAction extends Action
{
    protected function handle(mixed ...$args): int
    {
        /** @var Business $business */
        /** @var list<int> $customerIds */
        /** @var array<string, mixed> $changes */
        /** @var User $actor */
        [$business, $customerIds, $changes, $actor] = $args;
        $businessId = (int) $business->getKey();

        $ids = array_values(array_unique(array_map('intval', $customerIds)));

        if ($ids === []) {
            throw ValidationException::withMessages([
                'customers' => trans('parties.bulk_empty'),
            ]);
        }

        $allowed = ['group_id', 'credit_limit', 'payment_terms_days', 'status'];
        $updates = array_intersect_key($changes, array_flip($allowed));

        if ($updates === []) {
            throw ValidationException::withMessages([
                'changes' => trans('parties.bulk_no_changes'),
            ]);
        }

        if (array_key_exists('group_id', $updates) && $updates['group_id'] !== null
            && ! CustomerGroup::query()->where('business_id', $businessId)->whereKey((int) $updates['group_id'])->exists()) {
            throw ValidationException::withMessages([
                'group_id' => trans('parties.group_not_found'),
            ]);
        }

        if (array_key_exists('status', $updates) && ! in_array($updates['status'], [Customer::STATUS_ACTIVE, Customer::STATUS_BLOCKED], true)) {
            throw ValidationException::withMessages([
                'status' => trans('parties.bulk_bad_status'),
            ]);
        }

        $customers = Customer::query()
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->get();

        if ($customers->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'customers' => trans('parties.bulk_foreign'),
            ]);
        }

        // All-or-nothing: validate every row before updating any.
        foreach ($customers as $customer) {
            if ($customer->status !== Customer::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'customers' => trans('parties.bulk_not_active'),
                ]);
            }

            if ($customer->is_walk_in) {
                throw ValidationException::withMessages([
                    'customers' => trans('parties.bulk_walk_in'),
                ]);
            }
        }

        $updated = 0;
        foreach ($customers as $customer) {
            $customer->update($updates);
            $updated++;

            AuditLogger::record('parties.customer_updated', $customer, [
                'bulk' => true,
                'changes' => array_keys($updates),
            ], $actor, $businessId);
        }

        return $updated;
    }
}
