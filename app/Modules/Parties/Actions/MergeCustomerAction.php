<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Services\CreditControlService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Merge a duplicate customer into a survivor (F12.8). Mirrors the F3.6
 * product merge: the duplicate is archived and points at the survivor
 * (the redirect) — never deleted, never rewritten.
 *
 * No document is touched: posted history keeps pointing at the archived
 * customer, and future documents use the survivor. That is why the merge
 * REFUSES a duplicate with an open balance (outstanding posted invoices
 * or a non-zero opening balance): the receivables sub-ledger is
 * document-based (F11.3), so a GL transfer journal would not move the
 * outstanding, and rewriting `customer_id` on posted invoices would be
 * a history rewrite. Collect or settle the balance first, then merge.
 */
final class MergeCustomerAction extends Action
{
    protected function handle(mixed ...$args): Customer
    {
        /** @var Business $business */
        /** @var Customer $survivor */
        /** @var Customer $duplicate */
        /** @var User $actor */
        [$business, $survivor, $duplicate, $actor] = $args;
        $businessId = (int) $business->getKey();

        if ($survivor->getKey() === $duplicate->getKey()) {
            throw ValidationException::withMessages([
                'duplicate' => trans('parties.merge_same_customer'),
            ]);
        }

        if ($survivor->business_id !== $businessId || $duplicate->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'duplicate' => trans('parties.merge_not_active'),
            ]);
        }

        if ($survivor->status !== Customer::STATUS_ACTIVE || $duplicate->status !== Customer::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'duplicate' => trans('parties.merge_not_active'),
            ]);
        }

        $outstanding = app(CreditControlService::class)->outstandingFor($business, $duplicate);
        $opening = BigDecimal::of((string) $duplicate->opening_balance);

        if (! $outstanding->isZero() || ! $opening->isZero()) {
            throw ValidationException::withMessages([
                'duplicate' => trans('parties.merge_open_balance'),
            ]);
        }

        $duplicate->update([
            'status' => Customer::STATUS_ARCHIVED,
            'merged_into_customer_id' => (int) $survivor->getKey(),
        ]);

        AuditLogger::record('parties.customer_merged', $duplicate, [
            'merged_into_customer_id' => (int) $survivor->getKey(),
            'survivor_name' => $survivor->name,
        ], $actor, $businessId);

        return $duplicate->fresh();
    }
}
