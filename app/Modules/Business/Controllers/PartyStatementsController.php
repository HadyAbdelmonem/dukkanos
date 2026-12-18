<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\DocumentPdfService;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\AgingService;
use App\Modules\Parties\Services\PartyStatementService;
use App\Shared\Dates\DisplayDate;
use App\Shared\Money\MoneyFormatter;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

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

        $from = $this->parseDate($request->query('from')) ?? now()->startOfMonth()->toImmutable();
        $to = $this->parseDate($request->query('to')) ?? now()->startOfDay()->toImmutable();

        $statement = app(PartyStatementService::class)->forParty($businessModel, $partyType, $partyId, $from, $to);

        return Inertia::render('Business/Statements/PartyShow', [
            'business' => $businessModel,
            'partyType' => $partyType,
            'partyId' => $partyId,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'statement' => $statement,
            // F12.3: the WhatsApp click-to-send link
            // (null when the party has no phone).
            'whatsappUrl' => $this->whatsappUrl($businessModel, $partyType, $partyId, $from, $to, $statement),
        ]);
    }

    /**
     * The statement as a PDF download (F12.3): the same
     * period and lines as the page, rendered from a
     * server-side Blade through mPDF.
     */
    public function pdf(Request $request, int $business, string $partyType, int $partyId): BinaryFileResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Customer::class, $businessModel]);

        $from = $this->parseDate($request->query('from')) ?? now()->startOfMonth()->toImmutable();
        $to = $this->parseDate($request->query('to')) ?? now()->startOfDay()->toImmutable();

        $statement = app(PartyStatementService::class)->forParty($businessModel, $partyType, $partyId, $from, $to);

        $html = view('business.statements.print', [
            'business' => $businessModel,
            'partyType' => $partyType,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'statement' => $statement,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => (float) $statement['closing_balance'],
            'hideWords' => true,
        ])->render();

        $path = app(DocumentPdfService::class)->render($html);

        $filename = 'statement-'.$statement['party']['code'].'-'.$from->toDateString().'_'.$to->toDateString().'.pdf';

        return response()
            ->download($path, $filename, ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    /**
     * The WhatsApp click-to-send link (the F8.7 quotation
     * pattern): the party, the period and the closing
     * balance, addressed to the party's phone. Null when
     * the party has no phone. Click-to-send only.
     *
     * @param  array{party: array{name: string, code: string, opening_balance: string}, opening_balance: string, lines: list<array{date: string, type: string, number: string|null, debit: string, credit: string, running_balance: string}>, closing_balance: string}  $statement
     */
    private function whatsappUrl(Business $business, string $partyType, int $partyId, CarbonImmutable $from, CarbonImmutable $to, array $statement): ?string
    {
        $phone = $this->partyPhone($business, $partyType, $partyId);

        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        $text = __('statements.statement').' — '.$statement['party']['name']
            .' ('.$statement['party']['code'].')'
            .' — '.$business->name
            .' — '.DisplayDate::period($from->toDateString(), $to->toDateString())
            .' — '.__('statements.closing_balance').': '.MoneyFormatter::format($statement['closing_balance']);

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }

    private function partyPhone(Business $business, string $partyType, int $partyId): ?string
    {
        $party = match ($partyType) {
            'customer' => Customer::query()->where('business_id', $business->getKey())->find($partyId),
            'supplier' => Supplier::query()->where('business_id', $business->getKey())->find($partyId),
            default => null,
        };

        return $party?->phone;
    }

    public function aging(Request $request, int $business, string $partyType): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Customer::class, $businessModel]);

        $asOf = $this->parseDate($request->query('as_of')) ?? now()->startOfDay()->toImmutable();

        $parties = app(AgingService::class)->forBusiness($businessModel, $partyType, $asOf);

        // Batch B: search by party name/code, bucket totals over
        // the whole filtered set, then a 15-per-page cap.
        $q = is_string($request->query('q')) ? trim($request->query('q')) : '';

        if ($q !== '') {
            $parties = array_values(array_filter(
                $parties,
                fn (array $party): bool => mb_stripos($party['party']['name'], $q) !== false
                    || mb_stripos($party['party']['code'], $q) !== false,
            ));
        }

        $totals = [
            'current' => BigDecimal::zero(),
            'days_1_30' => BigDecimal::zero(),
            'days_31_60' => BigDecimal::zero(),
            'days_61_90' => BigDecimal::zero(),
            'days_90_plus' => BigDecimal::zero(),
            'total_outstanding' => BigDecimal::zero(),
        ];

        foreach ($parties as $party) {
            foreach (['current', 'days_1_30', 'days_31_60', 'days_61_90', 'days_90_plus'] as $bucket) {
                $totals[$bucket] = $totals[$bucket]->plus(BigDecimal::of($party['buckets'][$bucket]));
            }
            $totals['total_outstanding'] = $totals['total_outstanding']
                ->plus(BigDecimal::of($party['total_outstanding']));
        }

        $page = max(1, is_numeric($request->query('page')) ? (int) $request->query('page') : 1);
        $paginator = new LengthAwarePaginator(
            array_slice($parties, ($page - 1) * 15, 15),
            count($parties),
            15,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Business/Statements/Aging', [
            'business' => $businessModel,
            'partyType' => $partyType,
            'asOf' => $asOf->toDateString(),
            'parties' => $paginator,
            'filters' => ['q' => $q !== '' ? $q : null, 'as_of' => $asOf->toDateString()],
            'totals' => array_map(
                fn (BigDecimal $amount): string => (string) $amount->toScale(4),
                $totals,
            ),
        ]);
    }

    /**
     * An unparseable or non-string (array) date query value is
     * ignored in favour of the caller's default instead of
     * 500ing a read page (the CashSessionsController pattern).
     */
    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
