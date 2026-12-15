<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\Audit\AuditLogger;

/**
 * Activate or deactivate a payment method
 * (F5.5). Deactivation only stops new use —
 * the method stays visible and its history
 * is never deleted. There is no delete
 * endpoint.
 */
final class SetPaymentMethodActiveAction extends Action
{
    protected function handle(mixed ...$args): PaymentMethod
    {
        /** @var Business $business */
        /** @var PaymentMethod $method */
        /** @var User $actor */
        [$business, $method, $isActive, $actor] = $args;

        $method->update(['is_active' => $isActive]);

        AuditLogger::record('payment_method.status_changed', $method, [
            'is_active' => $isActive,
        ], $actor, (int) $business->getKey());

        return $method;
    }
}
