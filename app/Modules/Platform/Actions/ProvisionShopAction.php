<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Actions\Action;
use App\Modules\Business\Actions\CreateBranchAction;
use App\Modules\Business\Actions\CreateBusinessAction;
use App\Modules\Business\Actions\CreateCashAccountAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateWarehouseAction;
use App\Modules\Platform\Models\PlatformProvisioningRequest;
use App\Modules\Platform\Support\PlatformConflictException;
use App\Modules\Platform\Support\Subdomain;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Create a shop with its owner account in ONE transaction
 * (Phase 17, F17.4, P17-ADR-03).
 *
 * Business + settings + roles + accounting foundation (the
 * existing CreateBusinessAction), the owner `users` row, the
 * Owner membership, the default branch, warehouse and cashbox,
 * the idempotency ledger row and the platform audit row all
 * commit together or not at all — a shop is never left without
 * an owner, and an owner account is never left without its shop.
 *
 * Idempotency: the form carries an `idempotency_key`. A double
 * submit / retried request with the same key and the same
 * payload returns the already-created shop (`replayed: true`,
 * no password re-shown — it is never stored). The same key with
 * a different payload is a 409 (PlatformConflictException).
 *
 * One business per shop owner (P-6): the owner email must be a
 * NEW account. An existing email is refused with a clear
 * message — provisioning never resets or hijacks an existing
 * account's password — and `businesses.provisioned_owner_id` is unique
 * in the database, so a second provisioned shop for the same
 * owner is refused even if this action is bypassed.
 *
 * Credential delivery (P17-ADR-04): the temporary password
 * (supplied or generated) is returned once for the result
 * screen, never stored in plaintext and never logged. The
 * durable set-password-by-email path is Phase 19.
 *
 * @param  array{shop_name: string, activity_preset: string, subdomain?: string|null, owner_name: string, owner_email: string, temporary_password?: string|null, idempotency_key: string}  $data
 * @return array{business: Business, owner: User, temporary_password: string|null, replayed: bool}
 */
final class ProvisionShopAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var User $actor */
        /** @var array{shop_name: string, activity_preset: string, subdomain?: string|null, owner_name: string, owner_email: string, temporary_password?: string|null, idempotency_key: string} $data */
        [$actor, $data] = $args;

        $payloadHash = $this->payloadHash($data);

        $existing = PlatformProvisioningRequest::query()
            ->where('idempotency_key', $data['idempotency_key'])
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            if (! hash_equals($existing->payload_hash, $payloadHash)) {
                throw new PlatformConflictException(trans('platform.idempotency_conflict'));
            }

            $business = $existing->business()->first();
            $owner = $existing->owner()->first();

            if ($business === null || $owner === null) {
                throw new PlatformConflictException(trans('platform.idempotency_conflict'));
            }

            return [
                'business' => $business,
                'owner' => $owner,
                'temporary_password' => null,
                'replayed' => true,
            ];
        }

        $ownerEmail = Str::lower(trim($data['owner_email']));

        if (User::query()->where('email', $ownerEmail)->exists()) {
            throw ValidationException::withMessages([
                'owner_email' => trans('platform.owner_email_exists'),
            ]);
        }

        $subdomain = $this->resolveSubdomain($data);

        $temporaryPassword = ($data['temporary_password'] ?? null) !== null
            && $data['temporary_password'] !== ''
            ? $data['temporary_password']
            : $this->generatePassword();

        $owner = User::create([
            'name' => trim($data['owner_name']),
            'email' => $ownerEmail,
            'password' => Hash::make($temporaryPassword),
        ]);

        // The existing setup action: business, settings, template
        // roles, accounting foundation and the Owner membership.
        /** @var Business $business */
        $business = app(CreateBusinessAction::class)($owner, [
            'name' => trim($data['shop_name']),
            'activity_preset' => $data['activity_preset'],
            'provisioned_owner_id' => (int) $owner->getKey(),
            'subdomain' => $subdomain,
        ]);

        // Default branch, warehouse and cashbox, so the shop is
        // usable the moment it is created. The actor recorded on
        // these rows is the shop owner; the platform audit row
        // below names the platform owner who provisioned it.
        $branch = app(CreateBranchAction::class)($business, [
            'name_ar' => 'الفرع الرئيسي',
            'name_en' => 'Main Branch',
        ], $owner);

        app(CreateWarehouseAction::class)($business, [
            'name' => 'المخزن الرئيسي',
            'branch_id' => (int) $branch->getKey(),
        ], $owner);

        app(CreateCashAccountAction::class)($business, [
            'name_ar' => 'الخزنة الرئيسية',
            'name_en' => 'Main cashbox',
            'type' => CashAccount::TYPE_CASHBOX,
            'branch_id' => (int) $branch->getKey(),
        ], [(int) $owner->getKey()], $owner);

        PlatformProvisioningRequest::create([
            'idempotency_key' => $data['idempotency_key'],
            'actor_id' => $actor->getKey(),
            'payload_hash' => $payloadHash,
            'business_id' => $business->getKey(),
            'owner_user_id' => $owner->getKey(),
        ]);

        // Platform audit (F17.8): business_id null, the target
        // business in the payload. No password material, ever.
        AuditLogger::record('platform.shop_created', $business, [
            'target_business_id' => ['old' => null, 'new' => (int) $business->getKey()],
            'shop_name' => ['old' => null, 'new' => $business->name],
            'subdomain' => ['old' => null, 'new' => $subdomain],
            'owner_email' => ['old' => null, 'new' => $ownerEmail],
        ], $actor, null);

        return [
            'business' => $business,
            'owner' => $owner,
            'temporary_password' => $temporaryPassword,
            'replayed' => false,
        ];
    }

    /** @param array<string, mixed> $data */
    private function resolveSubdomain(array $data): string
    {
        $subdomain = isset($data['subdomain']) && is_string($data['subdomain'])
            ? Str::lower(trim($data['subdomain']))
            : '';

        if ($subdomain === '') {
            return Subdomain::generate((string) $data['shop_name']);
        }

        if (! Subdomain::isValid($subdomain)) {
            throw ValidationException::withMessages([
                'subdomain' => trans('platform.subdomain_invalid'),
            ]);
        }

        if (Business::query()->where('subdomain', $subdomain)->exists()) {
            throw ValidationException::withMessages([
                'subdomain' => trans('platform.subdomain_taken'),
            ]);
        }

        return $subdomain;
    }

    /**
     * HMAC of the canonical payload. The password participates in
     * the hash (a changed password under the same key is a
     * different payload) but is never stored or recoverable.
     *
     * @param  array<string, mixed>  $data
     */
    private function payloadHash(array $data): string
    {
        $canonical = [
            'shop_name' => trim((string) $data['shop_name']),
            'activity_preset' => (string) $data['activity_preset'],
            'subdomain' => isset($data['subdomain']) && is_string($data['subdomain'])
                ? Str::lower(trim($data['subdomain']))
                : null,
            'owner_name' => trim((string) $data['owner_name']),
            'owner_email' => Str::lower(trim((string) $data['owner_email'])),
            'temporary_password' => $data['temporary_password'] ?? null,
        ];

        return hash_hmac(
            'sha256',
            (string) json_encode($canonical, JSON_UNESCAPED_UNICODE),
            (string) config('app.key'),
        );
    }

    /** Letters + numbers, satisfying the app password policy. */
    private function generatePassword(): string
    {
        return Str::upper(Str::random(4))
            .Str::lower(Str::random(6))
            .random_int(10, 99)
            .Str::lower(Str::random(2));
    }
}
