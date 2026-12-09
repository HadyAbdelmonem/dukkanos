<?php

declare(strict_types=1);

namespace App\Modules\Parties\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Parties\Support\EgyptianPhone;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a customer (F5.1) with its contacts
 * and addresses. A non-zero opening balance
 * posts a real receivable journal (Dr
 * receivables / Cr opening_balance_equity)
 * in the same transaction — a zero balance
 * posts nothing. The balance is immutable
 * afterwards (correct it with a manual
 * journal, F4.5).
 */
final class CreateCustomerAction extends Action
{
    // $args: Business, array $data, array
    // $contacts, array $addresses, User $actor.
    protected function handle(mixed ...$args): Customer
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $contacts, $addresses, $actor] = $args;
        $businessId = (int) $business->getKey();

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

        if ($phone !== null && Customer::query()->where('business_id', $businessId)->where('phone', $phone)->where('status', '!=', Customer::STATUS_ARCHIVED)->exists()) {
            throw ValidationException::withMessages([
                'phone' => trans('parties.phone_duplicate'),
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

        return DB::transaction(function () use ($business, $businessId, $data, $contacts, $addresses, $actor, $groupId, $priceListId, $phone, $opening): Customer {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'customer', 'CUS-', 4,
            );
            $code = 'CUS-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $customer = Customer::create([
                'business_id' => $businessId,
                'group_id' => $groupId,
                'code' => $code,
                'name' => $data['name'],
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'tax_id' => $data['tax_id'] ?? null,
                // No explicit limit: the business
                // default (50000 unless changed in
                // settings). An explicit 0 stays 0
                // (cash terms) — only a missing/null
                // value defaults, like the payment
                // terms below.
                'credit_limit' => (string) ($data['credit_limit'] ?? $business->settings->default_customer_credit_limit ?? '50000'),
                // No explicit terms: the business default (7 days
                // unless changed in settings). An explicit 0 stays 0
                // (cash terms) — only a missing/null value defaults.
                'payment_terms_days' => (int) ($data['payment_terms_days'] ?? $business->settings->default_payment_terms_days ?? 7),
                'default_price_list_id' => $priceListId,
                'status' => $data['status'] ?? Customer::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
                'opening_balance' => (string) $opening->toScale(4),
                'tags' => $data['tags'] ?? null,
                'is_walk_in' => false,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
            ]);

            foreach ($contacts as $contact) {
                $customer->contacts()->create([
                    'name' => $contact['name'],
                    'role' => $contact['role'] ?? null,
                    'phone' => EgyptianPhone::normalize((string) $contact['phone']),
                    'email' => $contact['email'] ?? null,
                    'is_primary' => (bool) ($contact['is_primary'] ?? false),
                ]);
            }

            foreach ($addresses as $address) {
                $customer->addresses()->create([
                    'label' => $address['label'],
                    'governorate' => $address['governorate'] ?? null,
                    'city' => $address['city'] ?? null,
                    'address' => $address['address'] ?? null,
                    'is_default' => (bool) ($address['is_default'] ?? false),
                ]);
            }

            if ($opening->isPositive()) {
                $this->postOpening($business, $customer, $opening, $actor);
            }

            AuditLogger::record('parties.customer_created', $customer, [
                'code' => ['old' => null, 'new' => $code],
                'name' => ['old' => null, 'new' => $customer->name],
            ], $actor, $businessId);

            return $customer;
        });
    }

    private function postOpening(Business $business, Customer $customer, BigDecimal $opening, User $actor): void
    {
        $receivables = AccountMappingResolver::accountFor($business, 'receivables');
        $equity = AccountMappingResolver::accountFor($business, 'opening_balance_equity');

        if ($receivables === null || $equity === null) {
            throw ValidationException::withMessages([
                'opening_balance' => trans('accounting.opening_unmapped_role', ['role' => $receivables === null ? 'receivables' : 'opening_balance_equity']),
            ]);
        }

        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()->where('business_id', $business->getKey())->first();

        app(PostingService::class)->post(
            $business,
            'customer_opening',
            (int) $customer->getKey(),
            'COB-'.$customer->code,
            $settings->currency,
            '1',
            CarbonImmutable::now(),
            [
                ['gl_account_id' => (int) $receivables->getKey(), 'debit' => (string) $opening->toScale(4), 'credit' => '0'],
                ['gl_account_id' => (int) $equity->getKey(), 'debit' => '0', 'credit' => (string) $opening->toScale(4)],
            ],
            null,
            $actor,
        );
    }
}
