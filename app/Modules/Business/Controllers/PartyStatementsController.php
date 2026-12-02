<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Services\AgingService;
use App\Modules\Parties\Services\PartyStatementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Party statements and aging (F5.9,
 * E5.12): the statement (date range,
 * running balance, print-optimized) and
 * the aging buckets per party.
 */
final class PartyStatementsController
{
    use ResolvesBusiness;

    public function show(Request $request, int $business, string $partyType, int $partyId): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Customer::class, $businessModel]);

        $from = CarbonImmutable::parse((string) $request->query('from', now()->startOfMonth()->toDateString()));
        $to = CarbonImmutable::parse((string) $request->query('to', now()->toDateString()));

        $statement = app(PartyStatementService::class)->forParty($businessModel, $partyType, $partyId, $from, $to);

        return Inertia::render('Business/Statements/PartyShow', [
            'business' => $businessModel,
            'partyType' => $partyType,
            'partyId' => $partyId,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'statement' => $statement,
        ]);
    }

    public function aging(Request $request, int $business, string $partyType): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Customer::class, $businessModel]);

        $asOf = CarbonImmutable::parse((string) $request->query('as_of', now()->toDateString()));

        return Inertia::render('Business/Statements/Aging', [
            'business' => $businessModel,
            'partyType' => $partyType,
            'asOf' => $asOf->toDateString(),
            'parties' => app(AgingService::class)->forBusiness($businessModel, $partyType, $asOf),
        ]);
    }
}
