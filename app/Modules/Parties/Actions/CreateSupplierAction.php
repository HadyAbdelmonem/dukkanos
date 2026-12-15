<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Support\EgyptianPhone;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a supplier (F5.2) with its
 * contacts and addresses. A non-zero opening
 * balance posts a real payable journal (Dr
 * opening_balance_equity / Cr payables) in
 * the same transaction — a zero balance posts
 * nothing. The balance is immutable
 * afterwards (correct it with a manual
 * journal, F4.5).
 */
final class CreateSupplierAction extends Action
{
    // $args: Business, array $data, array
    // $contacts, array $addresses, User $actor.
    protected function handle(mixed ...$args): Supplier
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $contacts, $addresses, $actor] = $args;
        $businessId = (int) $business->getKey();

        $phone = isset($data['phone']) && $data['phone'] !== ''
            ? EgyptianPhone::normalize((string) $data['phone'])
            : null;

        if ($phone !== null && ! EgyptianPhone::isValidMobile($phone)) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_invalid'),
            ]);
        }

        if ($phone !== null && Supplier::query()->where('business_id', $businessId)->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_duplicate_supplier'),
            ]);
        }

        $opening = BigDecimal::of((string) ($data['opening_balance'] ?? '0'));

        if ($opening->isNegative()) {
            throw ValidationException::withMessages([
                'opening_balance' => trans('parties.opening_negative'),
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

        return DB::transaction(function () use ($business, $businessId, $data, $contacts, $addresses, $actor, $phone, $opening): Supplier {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'supplier', 'SUP-', 4,
            );
            $code = 'SUP-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $supplier = Supplier::create([
                'business_id' => $businessId,
                'code' => $code,
                'name' => $data['name'],
                'phone' => $phone,
                'tax_id' => $data['tax_id'] ?? null,
                'bank_account' => $data['bank_account'] ?? null,
                'group_name' => $data['group_name'] ?? null,
                'payment_terms_days' => (int) ($data['payment_terms_days'] ?? 0),
                'status' => $data['status'] ?? Supplier::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
                'opening_balance' => (string) $opening->toScale(4),
                'tags' => $data['tags'] ?? null,
                'is_walk_in' => false,
            ]);

            foreach ($contacts as $contact) {
                $supplier->contacts()->create([
                    'name' => $contact['name'],
                    'role' => $contact['role'] ?? null,
                    'phone' => EgyptianPhone::normalize((string) $contact['phone']),
                    'email' => $contact['email'] ?? null,
                    'is_primary' => (bool) ($contact['is_primary'] ?? false),
                ]);
            }

            foreach ($addresses as $address) {
                $supplier->addresses()->create([
                    'label' => $address['label'],
                    'governorate' => $address['governorate'] ?? null,
                    'city' => $address['city'] ?? null,
                    'address' => $address['address'] ?? null,
                    'is_default' => (bool) ($address['is_default'] ?? false),
                ]);
            }

            if ($opening->isPositive()) {
                $this->postOpening($business, $supplier, $opening, $actor);
            }

            AuditLogger::record('parties.supplier_created', $supplier, [
                'code' => ['old' => null, 'new' => $code],
                'name' => ['old' => null, 'new' => $supplier->name],
            ], $actor, $businessId);

            return $supplier;
        });
    }

    private function postOpening(Business $business, Supplier $supplier, BigDecimal $opening, User $actor): void
    {
        $payables = AccountMappingResolver::accountFor($business, 'payables');
        $equity = AccountMappingResolver::accountFor($business, 'opening_balance_equity');

        if ($payables === null || $equity === null) {
            throw ValidationException::withMessages([
                'opening_balance' => trans('accounting.opening_unmapped_role', ['role' => $payables === null ? 'payables' : 'opening_balance_equity']),
            ]);
        }

        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()->where('business_id', $business->getKey())->first();

        app(PostingService::class)->post(
            $business,
            'supplier_opening',
            (int) $supplier->getKey(),
            'SOB-'.$supplier->code,
            $settings->currency,
            '1',
            CarbonImmutable::now(),
            [
                ['gl_account_id' => (int) $equity->getKey(), 'debit' => (string) $opening->toScale(4), 'credit' => '0'],
                ['gl_account_id' => (int) $payables->getKey(), 'debit' => '0', 'credit' => (string) $opening->toScale(4)],
            ],
            null,
            $actor,
        );
    }
}
