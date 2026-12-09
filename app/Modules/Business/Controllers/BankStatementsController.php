<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Actions\AddBankStatementItemAction;
use App\Modules\Business\Actions\CompleteBankStatementAction;
use App\Modules\Business\Actions\ImportBankStatementAction;
use App\Modules\Business\Actions\MatchBankStatementItemAction;
use App\Modules\Business\Actions\UnmatchBankStatementItemAction;
use App\Modules\Business\Models\BankStatement;
use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\PermissionService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bank/wallet statement reconciliation (F11.4): import a CSV
 * statement, add lines by hand, match lines to ledger movements
 * manually, and complete. Import and matching post NOTHING.
 * View gates on the cash-ledger policy for THAT account;
 * mutations require `bank_statement.manage`.
 */
final class BankStatementsController
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business, int $account, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);

        Gate::authorize('viewLedger', $accountModel);

        // Batch C filters: status + statement period overlap.
        $status = (string) $request->query('status', '');
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $statements = BankStatement::query()
            ->where('business_id', $businessModel->getKey())
            ->where('cash_account_id', $accountModel->getKey())
            ->when(in_array($status, [BankStatement::STATUS_DRAFT, BankStatement::STATUS_COMPLETED], true),
                fn ($query) => $query->where('status', $status))
            ->when($dateFrom !== null, fn ($query) => $query->where('period_to', '>=', $dateFrom->toDateString()))
            ->when($dateTo !== null, fn ($query) => $query->where('period_from', '<=', $dateTo->toDateString()))
            ->orderByDesc('period_to')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Business/BankStatements/Index', [
            'business' => $businessModel,
            'account' => $accountModel,
            'statements' => $statements,
            'filters' => [
                'status' => in_array($status, [BankStatement::STATUS_DRAFT, BankStatement::STATUS_COMPLETED], true) ? $status : null,
                'date_from' => $dateFrom?->toDateString(),
                'date_to' => $dateTo?->toDateString(),
            ],
            'canManage' => $this->permissions->userCan($this->user(), $businessModel, 'bank_statement.manage'),
        ]);
    }

    public function create(int $business, int $account): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);

        $this->authorizeManage($businessModel);

        return Inertia::render('Business/BankStatements/Create', [
            'business' => $businessModel,
            'account' => $accountModel,
        ]);
    }

    public function store(Request $request, int $business, int $account): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);

        $this->authorizeManage($businessModel);

        $data = $request->validate([
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d'],
            'opening_balance' => ['required', 'numeric'],
            'closing_balance' => ['required', 'numeric'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ]);

        /** @var UploadedFile $file */
        $file = $data['file'];

        $statement = app(ImportBankStatementAction::class)(
            $businessModel,
            $accountModel,
            [
                'period_from' => $data['period_from'],
                'period_to' => $data['period_to'],
                'opening_balance' => (string) $data['opening_balance'],
                'closing_balance' => (string) $data['closing_balance'],
                'source_filename' => $file->getClientOriginalName(),
            ],
            $file->get(),
            $request->user(),
        );

        AuditLogger::record('bank_statement.imported', $statement, [
            'cash_account_id' => $accountModel->getKey(),
            'period_from' => $data['period_from'],
            'period_to' => $data['period_to'],
            'lines' => $statement->items()->count(),
        ]);

        return redirect()->route('businesses.cash-accounts.statements.show', [$businessModel, $accountModel, $statement]);
    }

    public function show(int $business, int $account, int $statement, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $statementModel = $this->statementFor($businessModel, $accountModel, $statement);

        Gate::authorize('viewLedger', $accountModel);

        $items = $statementModel->items()
            ->with('match')
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get();

        $computed = BigDecimal::of($statementModel->opening_balance);
        foreach ($items as $item) {
            $computed = $computed->plus(BigDecimal::of($item->amount));
        }

        // Candidate movements for the line the user picked to match
        // (D3): same account, same signed amount, date within ±3
        // days, posted, unmatched — LISTED, never pre-selected.
        $candidates = [];
        $selectedItemId = $request->query('match_item');
        if ($selectedItemId !== null && $statementModel->status === BankStatement::STATUS_DRAFT) {
            $selected = $items->firstWhere('id', (int) $selectedItemId);
            if ($selected !== null && $selected->match === null) {
                $occurred = $selected->occurred_on;
                $candidates = CashAccountMovement::query()
                    ->where('business_id', $businessModel->getKey())
                    ->where('cash_account_id', $accountModel->getKey())
                    ->where('posting_status', CashAccountMovement::STATUS_POSTED)
                    ->where('signed_amount', (string) BigDecimal::of($selected->amount)->toScale(4))
                    ->whereBetween('transaction_at', [
                        $occurred->copy()->subDays(3)->startOfDay(),
                        $occurred->copy()->addDays(3)->endOfDay(),
                    ])
                    ->whereDoesntHave('bankStatementMatch')
                    ->orderBy('transaction_at')
                    ->limit(20)
                    ->get(['id', 'movement_number', 'signed_amount', 'transaction_at', 'movement_type', 'external_reference']);
            }
        }

        return Inertia::render('Business/BankStatements/Show', [
            'business' => $businessModel,
            'account' => $accountModel,
            'statement' => $statementModel,
            'items' => $items,
            'unmatchedCount' => $items->whereNull('match')->count(),
            'computedClosing' => $computed->toScale(4)->__toString(),
            'candidates' => $candidates,
            'selectedItemId' => $selectedItemId !== null ? (int) $selectedItemId : null,
            'canManage' => $this->permissions->userCan($this->user(), $businessModel, 'bank_statement.manage'),
        ]);
    }

    public function addItem(Request $request, int $business, int $account, int $statement): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $statementModel = $this->statementFor($businessModel, $accountModel, $statement);

        $this->authorizeManage($businessModel);

        $data = $request->validate([
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'numeric'],
        ]);

        $item = app(AddBankStatementItemAction::class)(
            $businessModel,
            $statementModel,
            [
                'occurred_on' => $data['occurred_on'],
                'reference' => $data['reference'],
                'description' => $data['description'],
                'amount' => (string) $data['amount'],
            ],
            $request->user(),
        );

        AuditLogger::record('bank_statement.item_added', $statementModel, [
            'item_id' => $item->getKey(),
            'occurred_on' => $data['occurred_on'],
            'amount' => (string) $data['amount'],
        ]);

        return redirect()->route('businesses.cash-accounts.statements.show', [$businessModel, $accountModel, $statementModel]);
    }

    public function match(Request $request, int $business, int $account, int $statement): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $statementModel = $this->statementFor($businessModel, $accountModel, $statement);

        $this->authorizeManage($businessModel);

        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'movement_id' => ['required', 'integer'],
        ]);

        $item = $this->itemFor($statementModel, (int) $data['item_id']);

        $match = app(MatchBankStatementItemAction::class)(
            $businessModel, $item, (int) $data['movement_id'], $request->user(),
        );

        AuditLogger::record('bank_statement.matched', $statementModel, [
            'item_id' => $item->getKey(),
            'movement_id' => $match->cash_account_movement_id,
        ]);

        return redirect()->route('businesses.cash-accounts.statements.show', [$businessModel, $accountModel, $statementModel]);
    }

    public function unmatch(Request $request, int $business, int $account, int $statement): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $statementModel = $this->statementFor($businessModel, $accountModel, $statement);

        $this->authorizeManage($businessModel);

        $data = $request->validate([
            'item_id' => ['required', 'integer'],
        ]);

        $item = $this->itemFor($statementModel, (int) $data['item_id']);

        app(UnmatchBankStatementItemAction::class)($businessModel, $item, $request->user());

        AuditLogger::record('bank_statement.unmatched', $statementModel, [
            'item_id' => $item->getKey(),
        ]);

        return redirect()->route('businesses.cash-accounts.statements.show', [$businessModel, $accountModel, $statementModel]);
    }

    public function complete(Request $request, int $business, int $account, int $statement): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $statementModel = $this->statementFor($businessModel, $accountModel, $statement);

        $this->authorizeManage($businessModel);

        $statementModel = app(CompleteBankStatementAction::class)($businessModel, $statementModel, $request->user());

        AuditLogger::record('bank_statement.completed', $statementModel, [
            'cash_account_id' => $accountModel->getKey(),
        ]);

        return redirect()->route('businesses.cash-accounts.statements.show', [$businessModel, $accountModel, $statementModel]);
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'bank_statement.manage'), 403);
    }

    private function accountFor(Business $business, int $account): CashAccount
    {
        return CashAccount::query()->where('business_id', $business->getKey())->findOrFail($account);
    }

    private function statementFor(Business $business, CashAccount $account, int $statement): BankStatement
    {
        return BankStatement::query()
            ->where('business_id', $business->getKey())
            ->where('cash_account_id', $account->getKey())
            ->findOrFail($statement);
    }

    private function itemFor(BankStatement $statement, int $item): BankStatementItem
    {
        return BankStatementItem::query()
            ->where('bank_statement_id', $statement->getKey())
            ->findOrFail($item);
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Africa/Cairo');
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
