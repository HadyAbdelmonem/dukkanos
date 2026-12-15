<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Actions\RecordOwnerTransactionAction;
use App\Modules\Business\Actions\ReverseOwnerTransactionAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\OwnerTransaction;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Requests\ReverseOwnerTransactionRequest;
use App\Modules\Business\Requests\StoreOwnerTransactionRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Business\Services\PermissionService;
use App\Shared\Attribution\AttributionPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner transactions (F9.4, E9.7): other income, owner drawings
 * and capital injections. The record IS the posting — creating
 * one posts the cash movement + the journal in the same
 * transaction — and the three kinds are listed from this table
 * alone, so a sale, an expense or a transfer can never appear
 * here. A posted record cannot be edited; the correction path
 * is a reversal (flipped journal + compensating movement, the
 * row and both journals kept).
 */
final class OwnerTransactionsController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AttachmentService $attachments,
    ) {}

    public function index(Request $request, int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $query = OwnerTransaction::query()
            ->where('business_id', $business->getKey())
            ->with(['cashAccount:id,name_ar,name_en', 'counterAccount:id,code,name_ar,name_en', 'branch:id,name_ar']);

        if ($request->filled('kind') && in_array($request->string('kind')->toString(), OwnerTransaction::KINDS, true)) {
            $query->where('kind', $request->string('kind')->toString());
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), OwnerTransaction::STATUSES, true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('occurred_at', '>=', (string) $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('occurred_at', '<=', (string) $request->input('date_to'));
        }

        $records = $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(15)->withQueryString();

        $records->getCollection()->transform(fn (OwnerTransaction $record) => $this->recordRow($record));

        return Inertia::render('Business/OwnerTransactions/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'records' => $records,
            'filters' => $request->only(['kind', 'status', 'branch_id', 'date_from', 'date_to']),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function create(Request $request, int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $kind = $request->string('kind')->toString();

        if (! in_array($kind, OwnerTransaction::KINDS, true)) {
            $kind = OwnerTransaction::KIND_OTHER_INCOME;
        }

        return Inertia::render('Business/OwnerTransactions/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'kind' => $kind,
            'incomeAccounts' => $this->incomeAccountOptions($business),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'cashAccounts' => $this->cashAccountOptions($business),
        ]);
    }

    public function store(StoreOwnerTransactionRequest $request, int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $record = app(RecordOwnerTransactionAction::class)(
            $business,
            [
                'kind' => (string) $request->input('kind'),
                'cash_account_id' => (int) $request->input('cash_account_id'),
                'gl_account_id' => $request->input('gl_account_id') !== null ? (int) $request->input('gl_account_id') : null,
                'branch_id' => $request->input('branch_id') !== null ? (int) $request->input('branch_id') : null,
                'amount' => (string) $request->input('amount'),
                'occurred_at' => (string) $request->input('occurred_at'),
                'notes' => $request->input('notes'),
            ],
            $request->user(),
        );

        return redirect()->route('businesses.owner-transactions.show', [$business, $record]);
    }

    public function show(int $business, int $record): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $record = $this->recordFor($business, $record);
        $record->load(['cashAccount:id,name_ar,name_en,currency', 'counterAccount:id,code,name_ar,name_en', 'branch:id,name_ar', 'creator:id,name', 'reverser:id,name']);

        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'owner_transaction')
            ->where('source_id', (string) $record->getKey())
            ->orderBy('id')
            ->get()
            ->map(fn (CashAccountMovement $movement) => [
                'id' => $movement->getKey(),
                'movement_number' => $movement->movement_number,
                'movement_type' => $movement->movement_type,
                'direction' => $movement->direction,
                'signed_amount' => (string) $movement->signed_amount,
                'currency' => $movement->currency,
                'transaction_at' => $movement->transaction_at->format('Y-m-d H:i'),
                'status' => $movement->posting_status,
            ]);

        $attachments = $record->attachments()->with('uploader:id,name')->orderByDesc('id')->get()
            ->map(fn ($row) => [
                'id' => $row->getKey(),
                'original_name' => $row->original_name,
                'mime_type' => $row->mime_type,
                'size' => $row->size,
                'uploaded_by' => $row->uploader !== null ? $row->uploader->name : null,
                'created_at' => $row->created_at->format('Y-m-d H:i'),
                'download_url' => $this->attachments->downloadUrl($row),
            ]);

        return Inertia::render('Business/OwnerTransactions/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'attribution' => AttributionPresenter::for($record, $business),
            'record' => $this->recordRow($record),
            'movements' => $movements,
            'attachments' => $attachments,
            'journal' => $this->journalRow($record->journal),
            'reversalJournal' => $this->journalRow($record->reversalJournal),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function reverse(ReverseOwnerTransactionRequest $request, int $business, int $record): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $record = $this->recordFor($business, $record);

        app(ReverseOwnerTransactionAction::class)(
            $business, $record, (string) $request->input('reason'), $request->user(),
        );

        return redirect()->route('businesses.owner-transactions.show', [$business, $record]);
    }

    public function attach(AttachmentUploadRequest $request, int $business, int $record): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $record = $this->recordFor($business, $record);

        $this->attachments->store($business, $record, $request->file('file'), $request->user());

        return redirect()->route('businesses.owner-transactions.show', [$business, $record]);
    }

    private function recordFor(Business $business, int $record): OwnerTransaction
    {
        return OwnerTransaction::query()
            ->where('business_id', $business->getKey())
            ->where('id', $record)
            ->firstOrFail();
    }

    /**
     * Income accounts other income may credit: revenue +
     * credit-normal, excluding the control (4000) and the sales
     * accounts (4100 sales, 4200 returns, 4300 discounts, 4400
     * FX gains) — the E9.7 guard, mirrored server-side in the
     * action.
     *
     * @return array<int, array{id: int, code: string, name_ar: string, name_en: string}>
     */
    private function incomeAccountOptions(Business $business): array
    {
        return ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->where('account_type', ChartOfAccount::TYPE_REVENUE)
            ->where('normal_balance', ChartOfAccount::NORMAL_CREDIT)
            ->whereNotIn('code', RecordOwnerTransactionAction::FORBIDDEN_INCOME_CODES)
            ->where('is_active', true)
            ->select(['id', 'code', 'name_ar', 'name_en'])
            ->orderBy('code')
            ->get()
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->getKey(),
                'code' => $account->code,
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
            ])
            ->all();
    }

    /** @return array<int, array{id: int, name_ar: string, name_en: string, currency: string, type: string}> */
    private function cashAccountOptions(Business $business): array
    {
        return CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->where('currency', $business->base_currency)
            ->whereIn('type', [CashAccount::TYPE_CASHBOX, CashAccount::TYPE_BANK, CashAccount::TYPE_INSTAPAY, CashAccount::TYPE_WALLET])
            ->select(['id', 'name_ar', 'name_en', 'currency', 'type'])
            ->orderBy('name_ar')
            ->get()
            ->map(fn (CashAccount $account) => [
                'id' => $account->getKey(),
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'currency' => $account->currency,
                'type' => $account->type,
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private function recordRow(OwnerTransaction $record): array
    {
        return [
            'id' => $record->getKey(),
            'kind' => $record->kind,
            'document_number' => $record->document_number,
            'occurred_at' => $record->occurred_at->format('Y-m-d'),
            'amount' => (string) $record->amount,
            'currency' => $record->currency,
            'status' => $record->status,
            'notes' => $record->notes,
            'reversal_reason' => $record->reversal_reason,
            'cash_account' => $record->cashAccount !== null ? [
                'id' => $record->cashAccount->getKey(),
                'name_ar' => $record->cashAccount->name_ar,
                'name_en' => $record->cashAccount->name_en,
            ] : null,
            'counter_account' => $record->counterAccount !== null ? [
                'id' => $record->counterAccount->getKey(),
                'code' => $record->counterAccount->code,
                'name_ar' => $record->counterAccount->name_ar,
                'name_en' => $record->counterAccount->name_en,
            ] : null,
            'branch' => $record->branch !== null ? [
                'id' => $record->branch->getKey(),
                'name_ar' => $record->branch->name_ar,
            ] : null,
        ];
    }

    /** @return array{id: int, document_number: string}|null */
    private function journalRow(?JournalEntry $journal): ?array
    {
        if ($journal === null) {
            return null;
        }

        return [
            'id' => $journal->getKey(),
            'document_number' => $journal->document_number,
        ];
    }

    private function authorizeView(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'owner_transactions.view'), 403);
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless($this->canManage($business), 403);
    }

    private function canManage(Business $business): bool
    {
        return $this->permissions->userCan($this->user(), $business, 'owner_transactions.manage');
    }
}
