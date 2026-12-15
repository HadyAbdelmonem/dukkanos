<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\PostOpeningBalancesAction;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Requests\PostOpeningBalancesRequest;
use App\Modules\Accounting\Services\OpeningBalancesImportService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Accounting\Support\SystemAccountRole;
use App\Modules\Business\Controllers\ResolvesBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Opening balances wizard (F4.6): one page
 * with a section per category, posting one
 * balanced opening entry through the engine.
 */
final class OpeningBalancesController extends Controller
{
    use ResolvesBusiness;

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $business]);

        // The wizard shows each fixed category with
        // the account it maps to (or that it is
        // unmapped), so the user sees the problem
        // before submitting.
        $roles = ['cash', 'bank', 'e_wallet', 'receivables', 'inventory', 'payables', 'opening_balance_equity'];
        $mappings = [];

        foreach ($roles as $role) {
            $definition = SystemAccountRole::find($role);
            $account = AccountMappingResolver::accountFor($business, $role);

            $mappings[] = [
                'role' => $role,
                'name_ar' => $definition['name_ar'] ?? $role,
                'account' => $account === null ? null : [
                    'id' => $account->getKey(),
                    'code' => $account->code,
                    'name_ar' => $account->name_ar,
                ],
            ];
        }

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

        return Inertia::render('Accounting/OpeningBalances/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'mappings' => $mappings,
            'accounts' => $accounts,
        ]);
    }

    public function store(int $business, PostOpeningBalancesRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $business]);

        $data = $request->validated();

        $balances = [];
        foreach (['cash', 'bank', 'e_wallet', 'receivables', 'inventory', 'payables'] as $key) {
            $balances[$key] = (string) ($data['balances'][$key] ?? '0');
        }

        $otherLines = array_map(fn (array $line): array => [
            'gl_account_id' => (int) $line['gl_account_id'],
            'side' => $line['side'],
            'amount' => (string) $line['amount'],
        ], $data['other_lines'] ?? []);

        $entry = app(PostOpeningBalancesAction::class)(
            $business,
            CarbonImmutable::parse($data['posted_at']),
            $balances,
            $otherLines,
            $request->user(),
        );

        return redirect()->route('businesses.accounting.journals.show', [$business, $entry])
            ->with('success', trans('accounting.opening_posted'));
    }

    /** Downloadable CSV template for the opening-balances import. */
    public function template(int $business): HttpResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $businessModel]);

        $csv = "gl_account_code,side,amount\n1110,debit,5000\n1210,debit,12000\n2110,credit,3000\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="opening-balances-template.csv"',
        ]);
    }

    /**
     * CSV import wizard (F12.8): the upload form. The file is
     * `gl_account_code,side,amount` — one GL line per row.
     */
    public function import(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $businessModel]);

        return Inertia::render('Accounting/OpeningBalances/Import', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'sample' => "gl_account_code,side,amount\n1110,debit,5000\n1210,debit,12000\n2110,credit,3000\n",
        ]);
    }

    /**
     * CSV import wizard, step 2: parse the file and preview it. The
     * validated rows are stored in the session under a one-time token;
     * nothing is posted here.
     */
    public function preview(int $business, Request $request, OpeningBalancesImportService $parser): Response|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $businessModel]);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
            'posted_at' => ['required', 'date'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['file'];
        $parsed = $parser->parse((string) $file->getContent(), $businessModel);

        $token = null;
        if ($parsed['errors'] === [] && $parsed['rows'] !== []) {
            $token = (string) Str::uuid();
            $request->session()->put("opening_import.{$token}", [
                'business_id' => (int) $businessModel->getKey(),
                'posted_at' => (string) $validated['posted_at'],
                'rows' => array_map(fn (array $row): array => [
                    'gl_account_id' => $row['gl_account_id'],
                    'side' => $row['side'],
                    'amount' => $row['amount'],
                ], $parsed['rows']),
            ]);
        }

        $existing = JournalEntry::query()
            ->where('business_id', $businessModel->getKey())
            ->where('source_type', 'opening_balances')
            ->where('source_id', $businessModel->getKey())
            ->first();

        $payload = [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'parsed' => $parsed,
            'token' => $token,
            'existingDocumentNumber' => $existing?->document_number,
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Accounting/OpeningBalances/Preview', $payload);
    }

    /**
     * CSV import wizard, step 3: post the session's validated rows as
     * the opening entry. The token is one-time: a second confirm with
     * the same token is refused.
     */
    public function confirm(int $business, Request $request): RedirectResponse|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [JournalEntry::class, $businessModel]);

        $validated = $request->validate([
            'token' => ['required', 'string'],
        ]);

        $stored = $request->session()->pull("opening_import.{$validated['token']}");

        if (! is_array($stored)
            || ($stored['business_id'] ?? null) !== (int) $businessModel->getKey()
            || ($stored['rows'] ?? []) === []) {
            throw ValidationException::withMessages([
                'token' => trans('opening_import.token_invalid'),
            ]);
        }

        $entry = app(PostOpeningBalancesAction::class)(
            $businessModel,
            CarbonImmutable::parse((string) $stored['posted_at']),
            ['cash' => '0', 'bank' => '0', 'e_wallet' => '0', 'receivables' => '0', 'inventory' => '0', 'payables' => '0'],
            $stored['rows'],
            $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['journal_entry_id' => $entry->getKey(), 'document_number' => $entry->document_number], 201);
        }

        return redirect()->route('businesses.accounting.journals.show', [$businessModel, $entry])
            ->with('success', trans('accounting.opening_posted'));
    }
}
