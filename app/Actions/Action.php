<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Base Action (F1.5) — the conventions for all domain logic.
 *
 * - Domain logic lives in Actions/Services, never in controllers or Vue
 *   (Completeness Contract). Controllers are thin: they validate the
 *   request (Form Request), call one Action, and return a Resource/redirect.
 * - One Action does one thing. Its single entry point is `__invoke()`,
 *   which runs `handle()` inside a database transaction: a failure
 *   anywhere rolls back everything the Action wrote — including document
 *   numbers issued through `DocumentNumberService`, which is how a
 *   rollback releases the number (E1.4).
 * - Nested Actions share the caller's transaction (Laravel savepoints),
 *   so a parent Action can compose child Actions atomically.
 * - Actions receive validated data (arrays / DTOs / value objects), never
 *   raw requests, and never trust client-supplied totals — the server
 *   recalculates them (§2 API contract).
 * - Actions do not return HTTP responses and do not render views.
 *
 * Example:
 *
 *   final class CreateSalesInvoice extends Action
 *   {
 *       protected function handle(array $data): SalesInvoice { … }
 *   }
 *
 *   (new CreateSalesInvoice())($validatedData);
 */
abstract class Action
{
    final public function __invoke(mixed ...$args): mixed
    {
        return DB::transaction(fn () => $this->handle(...$args));
    }

    abstract protected function handle(mixed ...$args): mixed;
}
