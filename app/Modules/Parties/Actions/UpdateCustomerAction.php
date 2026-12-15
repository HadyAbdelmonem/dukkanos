<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Parties\Support\EgyptianPhone;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a customer (F5.1): scalar fields
 * plus a wholesale replace of contacts and
 * addresses. The code and the opening
 * balance are immutable — the code is the
 * customer's identity, and the opening
 * balance already posted its journal.
 */
final class UpdateCustomerAction extends Action
{
    // $args: Business, Customer, array $data,
    // array $contacts, array $addresses, User $actor.
    protected function handle(mixed ...$args): Customer
    {
        /** @var Business $business */
        /** @var Customer $customer */
        /** @var User $actor */
        [$business, $customer, $data, $contacts, $addresses, $actor] = $args;
        $businessId = (int) $business->getKey();

        if ($customer->is_walk_in) {
            throw ValidationException::withMessages([
                'name' => trans('parties.walk_in_immutable'),
            ]);
        }

        $groupId = $data['group_id'] ?? null;

        if ($groupId !== null && ! CustomerGroup::query()->where('business_id', $businessId)->whereKey($groupId)->exists()) {
            throw ValidationException::withMessages([
                'group_id' => trans('parties.group_not_found'),
            ]);
        }

        $priceListId = $data['default_price_list_id'] ?? null;

        if ($priceListId !== null && ! PriceList::query()->where('business_id', $businessId)->whereKey($priceListId)->exists()) {
            throw ValidationException::withMessages([
                'default_price_list_id' => trans('parties.price_list_not_found'),
            ]);
        }

        $phone = isset($data['phone']) && $data['phone'] !== ''
            ? EgyptianPhone::normalize((string) $data['phone'])
            : null;

        if ($phone !== null && ! EgyptianPhone::isValidMobile($phone)) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_invalid'),
            ]);
        }

        if ($phone !== null && Customer::query()->where('business_id', $businessId)->where('phone', $phone)->whereKeyNot($customer->getKey())->exists()) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_duplicate'),
            ]);
        }

        $primaryCount = count(array_filter($contacts, fn (array $c): bool => (bool) ($c['is_primary'] ?? false)));
        $defaultCount = count(array_filter($addresses, fn (array $a): bool => (bool) ($a['is_default'] ?? false)));

        if ($primaryCount > 1) {
            throw ValidationException::withMessages([
                'contacts' => trans('parties.one_primary_contact'),
            ]);
        }

        if ($defaultCount > 1) {
            throw ValidationException::withMessages([
                'addresses' => trans('parties.one_default_address'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $customer, $data, $contacts, $addresses, $actor, $groupId, $priceListId, $phone): Customer {
            $before = $customer->only(['name', 'status', 'credit_limit']);

            $customer->update([
                'group_id' => $groupId,
                'name' => $data['name'],
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'tax_id' => $data['tax_id'] ?? null,
                'credit_limit' => (string) ($data['credit_limit'] ?? '0'),
                'payment_terms_days' => (int) ($data['payment_terms_days'] ?? 0),
                'default_price_list_id' => $priceListId,
                'status' => $data['status'] ?? $customer->status,
                'notes' => $data['notes'] ?? null,
                'tags' => $data['tags'] ?? null,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? $customer->marketing_consent),
            ]);

            $customer->contacts()->delete();
            foreach ($contacts as $contact) {
                $customer->contacts()->create([
                    'name' => $contact['name'],
                    'role' => $contact['role'] ?? null,
                    'phone' => EgyptianPhone::normalize((string) $contact['phone']),
                    'email' => $contact['email'] ?? null,
                    'is_primary' => (bool) ($contact['is_primary'] ?? false),
                ]);
            }

            $customer->addresses()->delete();
            foreach ($addresses as $address) {
                $customer->addresses()->create([
                    'label' => $address['label'],
                    'governorate' => $address['governorate'] ?? null,
                    'city' => $address['city'] ?? null,
                    'address' => $address['address'] ?? null,
                    'is_default' => (bool) ($address['is_default'] ?? false),
                ]);
            }

            AuditLogger::record('parties.customer_updated', $customer, [
                'name' => ['old' => $before['name'], 'new' => $customer->name],
                'status' => ['old' => $before['status'], 'new' => $customer->status],
            ], $actor, $businessId);

            return $customer->fresh();
        });
    }
}
