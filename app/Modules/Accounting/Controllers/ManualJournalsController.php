<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\CreateManualJournalAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Requests\CreateManualJournalRequest;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\DayClose;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manual journals (F4.5): the create form and
 * the store, posting through F4.4's engine.
 */
final class ManualJournalsController extends Controller
{
    use ResolvesBusiness;

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $business]);

        $accounts = ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->orderBy('code')
            ->get(['id', 'code', 'name_ar', 'account_type', 'is_active'])
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->getKey(),
                'code' => $account->code,
                'name_ar' => $account->name_ar,
                'account_type' => $account->account_type,
                'is_active' => $account->is_active,
            ])->all();

        $branches = $business->branches()->orderBy('name_ar')->get(['id', 'name_ar'])->map(fn ($branch) => [
            'id' => $branch->getKey(),
            'name_ar' => $branch->name_ar,
        ])->all();

        $parties = Customer::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Customer $customer) => [
                'id' => $customer->getKey(),
                'name' => $customer->name,
                'party_type' => 'customer',
            ])
            ->concat(Supplier::query()
                ->where('business_id', $business->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Supplier $supplier) => [
                    'id' => $supplier->getKey(),
                    'name' => $supplier->name,
                    'party_type' => 'supplier',
                ]))
            ->values()
            ->all();

        $currencies = array_map(fn (array $currency) => [
            'code' => $currency['code'],
            'name_ar' => $currency['name_ar'],
            'name_en' => $currency['name_en'],
        ], Currencies::all());

        return Inertia::render('Accounting/Journals/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $accounts,
            'branches' => $branches,
            'parties' => $parties,
            'currencies' => $currencies,
            'baseCurrency' => $business->base_currency ?: 'EGP',
        ]);
    }

    public function store(int $business, CreateManualJournalRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $business]);

        $data = $request->validated();

        $entry = app(CreateManualJournalAction::class)(
            $business,
            CarbonImmutable::parse($data['posted_at']),
            $data['currency'],
            (string) $data['exchange_rate'],
            $data['branch_id'] ?? null,
            array_map(fn (array $line): array => [
                'gl_account_id' => (int) $line['gl_account_id'],
                'debit' => (string) $line['debit'],
                'credit' => (string) $line['credit'],
                'party_id' => $line['party_id'] ?? null,
                'party_type' => $line['party_type'] ?? null,
                'description' => $line['description'] ?? null,
            ], $data['lines']),
            $request->user(),
            $data['description'] ?? null,
        );

        // A locked day lets the owner post anyway (day_close.post_backdated),
        // and the override used to happen in silence with only an audit row.
        // Say it out loud: the entry went into a day that is already closed.
        $lockedDay = DayClose::query()
            ->where('business_id', $business->getKey())
            ->whereDate('date', CarbonImmutable::parse($data['posted_at'])->toDateString())
            ->where('status', DayClose::STATUS_LOCKED)
            ->exists();

        $redirect = redirect()->route('businesses.accounting.journals.show', [$business, $entry])
            ->with('success', trans('accounting.journal_posted'));

        return $lockedDay
            ? $redirect->with('warning', trans('accounting.journal_locked_day_override'))
            : $redirect;
    }
}
