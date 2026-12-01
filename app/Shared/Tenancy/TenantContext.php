<?php

declare(strict_types=1);

namespace App\Shared\Tenancy;

use App\Modules\Business\Models\Business;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The resolved tenant for the current request (F2.5, ADR-002).
 *
 * Bound as a per-request singleton (see AppServiceProvider), so the
 * middleware, the global scope, and any service share one instance.
 *
 * The context is SERVER-DERIVED ONLY: the ResolveTenantContext
 * middleware sets it from the route's `{business}` parameter plus
 * the authenticated user's ACTIVE membership. Nothing in it ever
 * comes from a request payload — a `business_id` (or branch /
 * warehouse / cash-account id) submitted by the client is
 * untrusted input and is never read here.
 *
 * When no business route is being served (console, seeders, login
 * pages, `/businesses` index, `/invites`), the context is empty
 * and the global scope stays inactive.
 */
final class TenantContext
{
    private ?Business $business = null;

    public function set(Business $business): void
    {
        $this->business = $business;
    }

    public function business(): ?Business
    {
        return $this->business;
    }

    public function hasBusiness(): bool
    {
        return $this->business !== null;
    }

    /**
     * @throws ModelNotFoundException when no tenant is resolved.
     */
    public function businessOrFail(): Business
    {
        if ($this->business === null) {
            throw new ModelNotFoundException('No tenant context resolved for this request.');
        }

        return $this->business;
    }

    public function clear(): void
    {
        $this->business = null;
    }
}
