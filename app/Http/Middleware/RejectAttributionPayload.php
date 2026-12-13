<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 20 (F20.3, P-10): attribution is set server-side from the
 * authenticated user, never accepted from a payload. A write
 * request carrying any attribution field — top-level or nested in
 * lines/splits, snake_case or camelCase, with or without the `_id`
 * suffix — is rejected with 422, not silently sanitised. Read
 * requests may filter by user freely. The e-invoice webhook is a
 * machine payload signed by HMAC, not a user payload, and is
 * exempt.
 */
final class RejectAttributionPayload
{
    /** @var list<string> */
    private const FIELDS = [
        'created_by', 'posted_by', 'confirmed_by', 'approved_by',
        'cancelled_by', 'dispatched_by', 'received_by', 'reversed_by',
        'reviewed_by', 'applied_by', 'counted_by', 'opened_by',
        'closed_by', 'voided_by',
    ];

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->is('einvoice/webhooks/*')) {
            return $next($request);
        }

        $found = $this->findAttributionField($request->all());

        if ($found !== null) {
            throw ValidationException::withMessages([
                $found => trans('attribution.payload_rejected'),
            ]);
        }

        return $next($request);
    }

    /** @param array<array-key, mixed> $input */
    private function findAttributionField(array $input, string $prefix = ''): ?string
    {
        foreach ($input as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_string($key) && $this->isAttributionField($key)) {
                return $path;
            }

            if (is_array($value)) {
                $nested = $this->findAttributionField($value, $path);
                if ($nested !== null) {
                    return $nested;
                }
            }
        }

        return null;
    }

    private function isAttributionField(string $key): bool
    {
        $normalised = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $key) ?? $key);
        $normalised = preg_replace('/_id$/', '', $normalised) ?? $normalised;

        return in_array($normalised, self::FIELDS, true);
    }
}
