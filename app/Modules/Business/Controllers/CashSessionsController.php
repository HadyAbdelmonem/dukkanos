<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\ConfirmCashSessionHandoverAction;
use App\Modules\Business\Actions\OpenCashSessionAction;
use App\Modules\Business\Actions\ReviewCashSessionAction;
use App\Modules\Business\Actions\SubmitCashSessionCloseAction;
use App\Modules\Business\Actions\SubmitCashSessionHandoverAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\CashSessionHandover;
use App\Modules\Business\Services\CashSessionService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Physical cash sessions (F9.2): open with a float, count at
 * close, review and lock, hand the drawer over. Sessions are
 * cashbox-only and one open session per account. Blind close:
 * when the business setting is on, the close form never receives
 * the expected amount — the server withholds it, it is not
 * merely hidden in the UI.
 */
final class CashSessionsController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly CashSessionService $sessions,
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business, int $account, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);

        Gate::authorize('viewLedger', $account);

        // Batch C filters: status, opened period, cashier (opener).
        $status = (string) $request->query('status', '');
        $cashierId = $request->integer('cashier_id');
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $sessions = CashSession::query()
            ->where('cash_account_id', $account->getKey())
            ->when(in_array($status, CashSession::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($cashierId !== 0, fn ($query) => $query->where('opened_by', $cashierId))
            ->when($dateFrom !== null, fn ($query) => $query->where('opened_at', '>=', $dateFrom->startOfDay()))
            ->when($dateTo !== null, fn ($query) => $query->where('opened_at', '<=', $dateTo->endOfDay()))
            ->with(['opener', 'holder', 'reviewer'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Business/CashSessions/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => $this->accountRow($account),
            'sessions' => $sessions,
            'filters' => [
                'status' => in_array($status, CashSession::STATUSES, true) ? $status : null,
                'cashier_id' => $cashierId === 0 ? null : $cashierId,
                'date_from' => $dateFrom?->toDateString(),
                'date_to' => $dateTo?->toDateString(),
            ],
            'statuses' => CashSession::STATUSES,
            'cashiers' => $this->memberOptions($business->getKey()),
            'canManage' => $this->permissions->userCan(
                $this->user(), $business, 'cash_session.manage', cashAccountId: $account->getKey()
            ),
        ]);
    }

    public function show(int $business, int $account, int $session): Response
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);
        $session = $this->sessionFor($account, $session);

        Gate::authorize('viewLedger', $account);

        $session->load(['opener', 'holder', 'closer', 'reviewer', 'handovers.outgoingUser', 'handovers.incomingUser']);

        // In blind mode the expected amount stays hidden while the
        // session is still open — showing it on the show page would
        // leak it before the count. Once the count is submitted the
        // reviewer (and the closer) may see it.
        $blind = (bool) $business->settings?->cash_session_blind_close;
        $showExpected = ! $blind || ! $session->isOpen();

        return Inertia::render('Business/CashSessions/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => $this->accountRow($account),
            'session' => $session,
            'summary' => $this->sessions->windowSummary($session),
            'movements' => $this->sessions->windowMovements($session),
            'expectedClosing' => $showExpected ? $this->sessions->expectedClosing($session) : null,
            'denominations' => CashSessionService::DENOMINATIONS,
            'members' => $this->memberOptions($business->getKey()),
            'canManage' => $this->permissions->userCan(
                $this->user(), $business, 'cash_session.manage', cashAccountId: $account->getKey()
            ),
            'canReview' => Gate::allows('reconcile', $account),
        ]);
    }

    public function create(int $business, int $account): Response
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);

        $this->authorizeManage($business, $account);

        return Inertia::render('Business/CashSessions/Open', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => $this->accountRow($account),
            'denominations' => CashSessionService::DENOMINATIONS,
        ]);
    }

    public function store(Request $request, int $business, int $account): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);

        $this->authorizeManage($business, $account);

        $data = $request->validate([
            'float_amount' => ['required', 'numeric', 'min:0'],
            'denominations' => ['nullable', 'array'],
            'denominations.*' => ['integer', 'min:0'],
            'opening_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $session = app(OpenCashSessionAction::class)(
            $business, $account,
            ['float_amount' => (string) $data['float_amount'], 'denominations' => $data['denominations'] ?? null, 'opening_note' => $data['opening_note'] ?? null],
            $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.sessions.show', [$business, $account, $session]);
    }

    public function closeForm(int $business, int $account, int $session): Response
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);
        $session = $this->sessionFor($account, $session);

        $this->authorizeManage($business, $account);

        $blind = (bool) $business->settings?->cash_session_blind_close;

        return Inertia::render('Business/CashSessions/Close', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => $this->accountRow($account),
            'session' => $session,
            'blind' => $blind,
            // Blind: the expected amount never leaves the server.
            'expectedClosing' => $blind ? null : $this->sessions->expectedClosing($session),
            'denominations' => CashSessionService::DENOMINATIONS,
        ]);
    }

    public function close(Request $request, int $business, int $account, int $session): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);
        $session = $this->sessionFor($account, $session);

        $this->authorizeManage($business, $account);

        $data = $request->validate([
            'counted_closing' => ['nullable', 'numeric', 'min:0'],
            'denominations' => ['nullable', 'array'],
            'denominations.*' => ['integer', 'min:0'],
            'variance_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        app(SubmitCashSessionCloseAction::class)(
            $business, $session,
            ['counted_closing' => isset($data['counted_closing']) ? (string) $data['counted_closing'] : null, 'denominations' => $data['denominations'] ?? null, 'variance_reason' => $data['variance_reason'] ?? null],
            $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.sessions.show', [$business, $account, $session]);
    }

    public function review(Request $request, int $business, int $account, int $session): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);
        $session = $this->sessionFor($account, $session);

        Gate::authorize('reconcile', $account);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        app(ReviewCashSessionAction::class)(
            $business, $session, $data['decision'], $data['reason'] ?? null, $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.sessions.show', [$business, $account, $session]);
    }

    public function handover(Request $request, int $business, int $account, int $session): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);
        $session = $this->sessionFor($account, $session);

        $this->authorizeManage($business, $account);

        $data = $request->validate([
            'incoming_user_id' => ['required', 'integer'],
            'outgoing_count' => ['required', 'numeric', 'min:0'],
        ]);

        $incoming = User::query()->findOrFail((int) $data['incoming_user_id']);

        app(SubmitCashSessionHandoverAction::class)(
            $business, $session, $incoming, (string) $data['outgoing_count'], $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.sessions.show', [$business, $account, $session]);
    }

    public function confirmHandover(Request $request, int $business, int $account, int $session, int $handover): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $account = $this->accountFor($business, $account);
        $session = $this->sessionFor($account, $session);

        $this->authorizeManage($business, $account);

        $handover = CashSessionHandover::query()
            ->where('cash_session_id', $session->getKey())
            ->where('id', $handover)
            ->firstOrFail();

        $data = $request->validate([
            'incoming_count' => ['required', 'numeric', 'min:0'],
        ]);

        app(ConfirmCashSessionHandoverAction::class)(
            $business, $handover, (string) $data['incoming_count'], $request->user(),
        );

        return redirect()->route('businesses.cash-accounts.sessions.show', [$business, $account, $session]);
    }

    private function accountFor(Business $business, int $account): CashAccount
    {
        return CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('id', $account)
            ->firstOrFail();
    }

    private function sessionFor(CashAccount $account, int $session): CashSession
    {
        return CashSession::query()
            ->where('cash_account_id', $account->getKey())
            ->where('id', $session)
            ->firstOrFail();
    }

    /** @return array{id: int, name_ar: string, name_en: string, currency: string, type: string} */
    private function accountRow(CashAccount $account): array
    {
        return [
            'id' => $account->getKey(),
            'name_ar' => $account->name_ar,
            'name_en' => $account->name_en,
            'currency' => $account->currency,
            'type' => $account->type,
        ];
    }

    /** @return array<int, array{id: int, name: string}> */
    private function memberOptions(int $businessId): array
    {
        return BusinessMember::query()
            ->where('business_id', $businessId)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->with('user:id,name')
            ->get()
            ->map(fn (BusinessMember $member) => [
                'id' => $member->user_id,
                'name' => $member->user->name,
            ])
            ->filter(fn (array $row) => $row['name'] !== '')
            ->sortBy(fn (array $row) => $row['name'])
            ->values()
            ->all();
    }

    private function authorizeManage(Business $business, CashAccount $account): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'cash_session.manage', cashAccountId: $account->getKey()),
            403
        );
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
