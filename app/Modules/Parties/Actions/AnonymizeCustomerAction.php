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
 * Anonymizes a customer on their request (F12.10, PDPL). The identity
 * is removed; the accounting records stay: the posted invoices,
 * journals and payments keep pointing at the (anonymized) row, and
 * the row is archived, never deleted — deleting it would break the
 * legally required records. The audit row carries NO personal data
 * (customer id + actor only): the old name/phone must not survive
 * in the audit trail either.
 */
final class AnonymizeCustomerAction extends Action
{
    /** The name an anonymized customer carries. */
    public const PLACEHOLDER_NAME = 'عميل محذوف البيانات';

    protected function handle(mixed ...$args): Customer
    {
        /** @var Business $business */
        /** @var Customer $customer */
        /** @var User $actor */
        [$business, $customer, $actor] = $args;
        $businessId = (int) $business->getKey();

        if ((int) $customer->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'customer' => trans('parties.customer_foreign'),
            ]);
        }

        if ($customer->is_walk_in) {
            throw ValidationException::withMessages([
                'customer' => trans('parties.anonymize_walk_in'),
            ]);
        }

        if ($customer->status === Customer::STATUS_ARCHIVED) {
            throw ValidationException::withMessages([
                'customer' => trans('parties.anonymize_archived'),
            ]);
        }

        // A customer whose money is still outstanding cannot be
        // anonymized until it is settled — collections would lose
        // the debtor. Same guard as the F12.8 merge.
        $outstanding = app(CreditControlService::class)->outstandingFor($business, $customer);
        $opening = BigDecimal::of((string) $customer->opening_balance);

        if (! $outstanding->isZero() || ! $opening->isZero()) {
            throw ValidationException::withMessages([
                'customer' => trans('parties.anonymize_open_balance'),
            ]);
        }

        $customer->contacts()->delete();
        $customer->addresses()->delete();

        $customer->update([
            'name' => self::PLACEHOLDER_NAME,
            'phone' => null,
            'tax_id' => null,
            'notes' => null,
            'tags' => null,
            'marketing_consent' => false,
            'status' => Customer::STATUS_ARCHIVED,
        ]);

        AuditLogger::record('parties.customer_anonymized', $customer, [
            'customer_id' => (int) $customer->getKey(),
        ], $actor, $businessId);

        return $customer->fresh();
    }
}
