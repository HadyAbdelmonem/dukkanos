<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Support\EgyptianPhone;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a supplier (F5.2): scalar fields
 * plus a wholesale replace of contacts and
 * addresses. The code and the opening
 * balance are immutable — the code is the
 * supplier's identity, and the opening
 * balance already posted its journal.
 */
final class UpdateSupplierAction extends Action
{
    // $args: Business, Supplier, array $data,
    // array $contacts, array $addresses, User $actor.
    protected function handle(mixed ...$args): Supplier
    {
        /** @var Business $business */
        /** @var Supplier $supplier */
        /** @var User $actor */
        [$business, $supplier, $data, $contacts, $addresses, $actor] = $args;
        $businessId = (int) $business->getKey();

        $phone = isset($data['phone']) && $data['phone'] !== ''
            ? EgyptianPhone::normalize((string) $data['phone'])
            : null;

        if ($phone !== null && ! EgyptianPhone::isValidMobile($phone)) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_invalid'),
            ]);
        }

        if ($phone !== null && Supplier::query()->where('business_id', $businessId)->where('phone', $phone)->whereKeyNot($supplier->getKey())->exists()) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_duplicate_supplier'),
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

        return DB::transaction(function () use ($businessId, $supplier, $data, $contacts, $addresses, $actor, $phone): Supplier {
            $before = $supplier->only(['name', 'status']);

            $supplier->update([
                'name' => $data['name'],
                'phone' => $phone,
                'tax_id' => $data['tax_id'] ?? null,
                'bank_account' => $data['bank_account'] ?? null,
                'group_name' => $data['group_name'] ?? null,
                'payment_terms_days' => (int) ($data['payment_terms_days'] ?? 0),
                'status' => $data['status'] ?? $supplier->status,
                'notes' => $data['notes'] ?? null,
                'tags' => $data['tags'] ?? null,
            ]);

            $supplier->contacts()->delete();
            foreach ($contacts as $contact) {
                $supplier->contacts()->create([
                    'name' => $contact['name'],
                    'role' => $contact['role'] ?? null,
                    'phone' => EgyptianPhone::normalize((string) $contact['phone']),
                    'email' => $contact['email'] ?? null,
                    'is_primary' => (bool) ($contact['is_primary'] ?? false),
                ]);
            }

            $supplier->addresses()->delete();
            foreach ($addresses as $address) {
                $supplier->addresses()->create([
                    'label' => $address['label'],
                    'governorate' => $address['governorate'] ?? null,
                    'city' => $address['city'] ?? null,
                    'address' => $address['address'] ?? null,
                    'is_default' => (bool) ($address['is_default'] ?? false),
                ]);
            }

            AuditLogger::record('parties.supplier_updated', $supplier, [
                'name' => ['old' => $before['name'], 'new' => $supplier->name],
                'status' => ['old' => $before['status'], 'new' => $supplier->status],
            ], $actor, $businessId);

            return $supplier->fresh();
        });
    }
}
