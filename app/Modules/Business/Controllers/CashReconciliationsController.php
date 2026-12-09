<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Actions\ApproveCashReconciliationAction;
use App\Modules\Business\Actions\CreateCashReconciliationAction;
use App\Modules\Business\Actions\MatchReconciliationMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Business\Models\ReconciliationMatch;
use App\Modules\Business\Services\DayCloseService;
use App\Shared\Audit\AuditLogger;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cash reconciliation tool (F5.9,
 * E5.17): create a reconciliation (expected
 * vs counted closing), match movements to
 * statement lines manually, and approve —
 * a non-zero variance posts the approved
 * adjustment (a movement + a journal).
 */
final class CashReconciliationsController
{
    use ResolvesBusiness;

    public function index(int $business, int $account, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);

        Gate::authorize('viewLedger', $accountModel);

        // Batch C filters: status + reconciliation period.
        $status = (string) $request->query('status', '');
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $reconciliations = CashReconciliation::query()
            ->where('business_id', $businessModel->getKey())
            ->where('cash_account_id', $accountModel->getKey())
            ->when(in_array($status, [CashReconciliation::STATUS_DRAFT, CashReconciliation::STATUS_COMPLETED], true),
                fn ($query) => $query->where('status', $status))
            ->when($dateFrom !== null, fn ($query) => $query->where('reconciliation_date', '>=', $dateFrom->toDateString()))
            ->when($dateTo !== null, fn ($query) => $query->where('reconciliation_date', '<=', $dateTo->toDateString()))
            ->orderByDesc('reconciliation_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Business/CashReconciliations/Index', [
            'business' => $businessModel,
            'account' => $accountModel,
            'reconciliations' => $reconciliations,
            'filters' => [
                'status' => in_array($status, [CashReconciliation::STATUS_DRAFT, CashReconciliation::STATUS_COMPLETED], true) ? $status : null,
                'date_from' => $dateFrom?->toDateString(),
                'date_to' => $dateTo?->toDateString(),
            ],
            'canReconcile' => Gate::allows('reconcile', $accountModel),
        ]);
    }

    public function create(int $business, int $account): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);

        Gate::authorize('viewLedger', $accountModel);

        return Inertia::render('Business/CashReconciliations/Create', [
            'business' => $businessModel,
            'account' => $accountModel,
            'expectedClosing' => CashAccountMovement::balanceFor($accountModel),
        ]);
    }

    public function store(Request $request, int $business, int $account): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);

        Gate::authorize('reconcile', $accountModel);

        $data = $request->validate([
            'reconciliation_date' => ['nullable', 'date'],
            'counted_closing' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $reconciliation = app(CreateCashReconciliationAction::class)(
            $businessModel,
            ['cash_account_id' => $accountModel->getKey(), ...$data],
            $request->user(),
        );

        AuditLogger::record('cash_reconciliation.created', $reconciliation, [
            'cash_account_id' => $accountModel->getKey(),
            'expected_closing' => $reconciliation->expected_closing,
            'counted_closing' => $reconciliation->counted_closing,
        ]);

        return redirect()->route('businesses.cash-accounts.reconciliations.show', [$businessModel, $accountModel, $reconciliation]);
    }

    public function show(int $business, int $account, int $reconciliation): Response
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $reconciliationModel = $this->reconciliationFor($businessModel, $accountModel, $reconciliation);

        Gate::authorize('viewLedger', $accountModel);

        // Point-in-time bound (F11.3, F10.3 residual):
        // transaction_at is a UTC timestamp, so a plain
        // whereDate would drop movements made after
        // midnight UTC but still inside the Cairo
        // reconciliation day. The end is the next local
        // midnight in UTC (DST-safe, DayCloseService).
        [, $end] = app(DayCloseService::class)->dayBounds(
            $businessModel, $reconciliationModel->reconciliation_date->toDateString(),
        );

        $movements = CashAccountMovement::query()
            ->where('business_id', $businessModel->getKey())
            ->where('cash_account_id', $accountModel->getKey())
            ->where('transaction_at', '<', $end)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $matched = ReconciliationMatch::query()
            ->where('cash_reconciliation_id', $reconciliationModel->getKey())
            ->pluck('statement_reference', 'cash_account_movement_id');

        return Inertia::render('Business/CashReconciliations/Show', [
            'business' => $businessModel,
            'account' => $accountModel,
            'reconciliation' => $reconciliationModel,
            'movements' => $movements,
            'matched' => $matched,
            'canReconcile' => Gate::allows('reconcile', $accountModel),
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($businessModel, $this->user(), 'cash_reconciliation', $reconciliationModel->getKey()),
        ]);
    }

    public function approve(Request $request, int $business, int $account, int $reconciliation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $reconciliationModel = $this->reconciliationFor($businessModel, $accountModel, $reconciliation);

        Gate::authorize('reconcile', $accountModel);

        app(ApproveCashReconciliationAction::class)($businessModel, $reconciliationModel, $request->user());

        AuditLogger::record('cash_reconciliation.approved', $reconciliationModel, [
            'cash_account_id' => $accountModel->getKey(),
            'variance' => $reconciliationModel->variance,
        ]);

        return redirect()->route('businesses.cash-accounts.reconciliations.show', [$businessModel, $accountModel, $reconciliationModel]);
    }

    public function match(Request $request, int $business, int $account, int $reconciliation): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);
        $accountModel = $this->accountFor($businessModel, $account);
        $reconciliationModel = $this->reconciliationFor($businessModel, $accountModel, $reconciliation);

        Gate::authorize('reconcile', $accountModel);

        $data = $request->validate([
            'movement_id' => ['required', 'integer'],
            'statement_reference' => ['required', 'string', 'max:128'],
        ]);

        app(MatchReconciliationMovementAction::class)(
            $businessModel, $reconciliationModel, (int) $data['movement_id'], $data['statement_reference'], $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.reconciliations.show', [$businessModel, $accountModel, $reconciliationModel]);
    }

    private function accountFor(Business $business, int $account): CashAccount
    {
        return CashAccount::query()->where('business_id', $business->getKey())->findOrFail($account);
    }

    private function reconciliationFor(Business $business, CashAccount $account, int $reconciliation): CashReconciliation
    {
        return CashReconciliation::query()
            ->where('business_id', $business->getKey())
            ->where('cash_account_id', $account->getKey())
            ->findOrFail($reconciliation);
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
