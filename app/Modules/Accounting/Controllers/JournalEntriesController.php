<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\ReverseJournalEntryAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\JournalSourceLink;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Journal viewer (F4.7): the filtered list,
 * one entry with its source link, and the
 * reversal (F4.5).
 */
final class JournalEntriesController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [JournalEntry::class, $business]);

        $query = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->with(['lines', 'period']);

        if ($request->filled('period_id')) {
            $query->where('period_id', (int) $request->input('period_id'));
        }

        if ($request->filled('source_type')) {
            $query->where('source_type', $request->input('source_type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->input('to'));
        }

        if ($request->filled('q')) {
            $query->where('document_number', 'like', '%'.$request->input('q').'%');
        }

        $entries = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15)
            ->withQueryString();

        $entries->getCollection()->transform(fn (JournalEntry $entry) => $this->row($entry));

        $periods = AccountingPeriod::query()
            ->where('business_id', $business->getKey())
            ->orderBy('period_start')
            ->get(['id', 'fiscal_year', 'period_start', 'period_end', 'status'])
            ->map(fn (AccountingPeriod $period) => [
                'id' => $period->getKey(),
                'fiscal_year' => $period->fiscal_year,
                'period_start' => $period->period_start->toDateString(),
                'period_end' => $period->period_end->toDateString(),
                'status' => $period->status,
            ])->all();

        // Full source filter: every source type actually present
        // for this business, plus the core system sources, each
        // with its Arabic label (unknown types fall back to the
        // raw key rather than hiding entries).
        $present = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->distinct()
            ->pluck('source_type')
            ->all();
        $sourceTypes = array_values(array_unique(array_merge(
            ['manual_journal', 'journal_reversal', 'opening_balances'],
            $present,
        )));
        sort($sourceTypes);
        $sources = array_map(fn (string $source) => [
            'value' => $source,
            'label' => trans()->has("accounting.source_type_{$source}")
                ? trans("accounting.source_type_{$source}")
                : $source,
        ], $sourceTypes);

        return Inertia::render('Accounting/Journals/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'entries' => $entries,
            'periods' => $periods,
            'sources' => $sources,
            'filters' => $request->only(['period_id', 'source_type', 'status', 'from', 'to', 'q']),
        ]);
    }

    public function show(int $business, int $entry): Response
    {
        $business = $this->accessibleBusiness($business);

        $entry = $this->resolveEntry($business->getKey(), $entry);
        Gate::authorize('view', [JournalEntry::class, $business]);

        $entry->load(['lines.account', 'period']);

        return Inertia::render('Accounting/Journals/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'attribution' => AttributionPresenter::for($entry, $business),
            'sourceLink' => JournalSourceLink::for($business, $entry),
            'entry' => [
                'id' => $entry->getKey(),
                'document_number' => $entry->document_number,
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
                'currency' => $entry->currency,
                'exchange_rate' => $entry->exchange_rate,
                'status' => $entry->status,
                'description' => $entry->description,
                'reversed_by_id' => $entry->reversed_by_id,
                'period' => [
                    'fiscal_year' => $entry->period->fiscal_year,
                    'period_start' => $entry->period->period_start->toDateString(),
                    'period_end' => $entry->period->period_end->toDateString(),
                ],
                'created_at' => $entry->created_at->toDateTimeString(),
                'posted_at' => $entry->created_at->toDateTimeString(),
                'debit_total' => number_format((float) $entry->lines->sum(fn ($line) => (float) $line->debit), 4, '.', ''),
                'credit_total' => number_format((float) $entry->lines->sum(fn ($line) => (float) $line->credit), 4, '.', ''),
                'base_debit_total' => number_format((float) $entry->lines->sum(fn ($line) => (float) $line->base_debit), 4, '.', ''),
                'base_credit_total' => number_format((float) $entry->lines->sum(fn ($line) => (float) $line->base_credit), 4, '.', ''),
                'lines' => $entry->lines->map(fn ($line) => [
                    'id' => $line->getKey(),
                    'account_code' => $line->account->code,
                    'account_name' => $line->account->name_ar,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                    'base_debit' => $line->base_debit,
                    'base_credit' => $line->base_credit,
                    'description' => $line->description,
                    'party_id' => $line->party_id,
                    'party_type' => $line->party_type,
                ])->all(),
            ],
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, request()->user(), 'journal_entry', $entry->getKey()),
        ]);
    }

    public function reverse(int $business, int $entry): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $entry = $this->resolveEntry($business->getKey(), $entry);
        Gate::authorize('reverse', [JournalEntry::class, $business]);

        $reversal = app(ReverseJournalEntryAction::class)(
            $entry,
            CarbonImmutable::now(),
            request()->user(),
        );

        return redirect()->route('businesses.accounting.journals.show', [$business, $reversal])
            ->with('success', trans('accounting.journal_reversed'));
    }

    private function resolveEntry(int $businessId, int $entryId): JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $businessId)
            ->findOrFail($entryId);
    }

    /** @return array<string, mixed> */
    private function row(JournalEntry $entry): array
    {
        $debit = $entry->lines->sum(fn ($line) => (float) $line->base_debit);
        $credit = $entry->lines->sum(fn ($line) => (float) $line->base_credit);

        return [
            'id' => $entry->getKey(),
            'document_number' => $entry->document_number,
            'source_type' => $entry->source_type,
            'status' => $entry->status,
            'currency' => $entry->currency,
            'description' => $entry->description,
            'period' => $entry->period === null ? null : $entry->period->period_start->toDateString(),
            'posted_at' => $entry->created_at->toDateTimeString(),
            'debit_total' => number_format($debit, 4, '.', ''),
            'credit_total' => number_format($credit, 4, '.', ''),
        ];
    }
}
