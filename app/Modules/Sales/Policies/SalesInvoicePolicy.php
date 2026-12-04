<?php

declare(strict_types=1);

namespace App\Modules\Sales\Policies;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * Sales invoice policy (F8.2). Reads are
 * gated on `sales.view`; creating, updating,
 * posting and checking out are gated on
 * `sales.manage` — tenant scope, no
 * per-record scoping beyond the business.
 */
final class SalesInvoicePolicy
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function viewAny(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function view(User $user, Business $business, SalesInvoice $invoice): bool
    {
        return (int) $invoice->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.view');
    }

    public function create(User $user, Business $business): bool
    {
        return $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function update(User $user, Business $business, SalesInvoice $invoice): bool
    {
        return (int) $invoice->business_id === (int) $business->getKey()
            && $invoice->isDraft()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function post(User $user, Business $business, SalesInvoice $invoice): bool
    {
        // No draft requirement here: the
        // action itself decides — a replay
        // with the same key returns the posted
        // invoice, a different key refuses.
        // (The F7.1 purchase policy does the
        // same.)
        return (int) $invoice->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.manage');
    }

    public function cancel(User $user, Business $business, SalesInvoice $invoice): bool
    {
        // No posted requirement here: the
        // action itself decides — a draft or
        // an already-cancelled invoice
        // refuses with its own error. (The
        // post method above does the same.)
        return (int) $invoice->business_id === (int) $business->getKey()
            && $this->permissions->userCan($user, $business, 'sales.cancel_invoice');
    }

    public function viewProfit(User $user, Business $business, ?SalesInvoice $invoice = null): bool
    {
        // The invoice is optional: the
        // pricing preview (F8.11) authorizes
        // with the class string and no
        // invoice, the show/list pages pass
        // the invoice they render.
        if ($invoice !== null && (int) $invoice->business_id !== (int) $business->getKey()) {
            return false;
        }

        return $this->permissions->userCan($user, $business, 'sales.view_profit');
    }
}
