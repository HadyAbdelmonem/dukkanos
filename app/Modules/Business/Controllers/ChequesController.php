<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Actions\RecordChequeAction;
use App\Modules\Business\Actions\TransitionChequeAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Requests\StoreChequeRequest;
use App\Modules\Business\Requests\TransitionChequeRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cheques (F9.5, E9.8): customer cheques received and supplier
 * cheques issued. Receiving posts at once (Dr cheques under
 * collection 1430 / Cr receivables) and settles the invoice
 * like a receipt; issuing posts at once (Dr payables / Cr
 * cheques payable 2300). Every transition posts its own
 * journal (or none, for the deposit) in the same transaction
 * as the status change, and a duplicate or out-of-order
 * transition is refused.
 */
final class ChequesController extends Controller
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

        $query = Cheque::query()
            ->where('business_id', $business->getKey())
            ->with(['customer:id,name', 'supplier:id,name', 'endorsedSupplier:id,name', 'branch:id,name_ar']);

        // Batch D: cheque-number / document search.
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($sub) use ($search): void {
                $sub->where('cheque_number', 'like', '%'.$search.'%')
                    ->orWhere('document_number', 'like', '%'.$search.'%')
                    ->orWhere('bank_name', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('direction') && in_array($request->string('direction')->toString(), Cheque::DIRECTIONS, true)) {
            $query->where('direction', $request->string('direction')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('party_id')) {
            $query->where(function ($sub) use ($request) {
                $sub->where('customer_id', (int) $request->input('party_id'))
                    ->orWhere('supplier_id', (int) $request->input('party_id'))
                    ->orWhere('endorsed_to_supplier_id', (int) $request->input('party_id'));
            });
        }

        if ($request->boolean('due_soon')) {
            $query->whereDate('due_date', '<=', CarbonImmutable::now($business->timezone)->addDays(7)->toDateString())
                ->whereIn('status', [Cheque::STATUS_IN_HAND, Cheque::STATUS_DEPOSITED, Cheque::STATUS_ISSUED]);
        }

        if ($request->filled('due_from')) {
            $query->whereDate('due_date', '>=', (string) $request->input('due_from'));
        }

        if ($request->filled('due_to')) {
            $query->whereDate('due_date', '<=', (string) $request->input('due_to'));
        }

        $cheques = $query->orderBy('due_date')->orderByDesc('id')->paginate(15)->withQueryString();

        $cheques->getCollection()->transform(fn (Cheque $cheque) => $this->chequeRow($cheque));

        return Inertia::render('Business/Cheques/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'cheques' => $cheques,
            'filters' => $request->only(['search', 'direction', 'status', 'party_id', 'due_soon', 'due_from', 'due_to']),
            'customers' => Customer::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function create(Request $request, int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $direction = $request->string('direction')->toString();

        if (! in_array($direction, Cheque::DIRECTIONS, true)) {
            $direction = Cheque::DIRECTION_RECEIVED;
        }

        return Inertia::render('Business/Cheques/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'direction' => $direction,
            'customers' => Customer::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'bankAccounts' => $this->bankAccountOptions($business),
            'salesInvoices' => $this->salesInvoiceOptions($business),
            'purchaseInvoices' => $this->purchaseInvoiceOptions($business),
        ]);
    }

    public function store(StoreChequeRequest $request, int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $cheque = app(RecordChequeAction::class)(
            $business,
            [
                'direction' => (string) $request->input('direction'),
                'customer_id' => $request->input('customer_id') !== null ? (int) $request->input('customer_id') : null,
                'supplier_id' => $request->input('supplier_id') !== null ? (int) $request->input('supplier_id') : null,
                'branch_id' => $request->input('branch_id') !== null ? (int) $request->input('branch_id') : null,
                'bank_name' => (string) $request->input('bank_name'),
                'cheque_number' => (string) $request->input('cheque_number'),
                'amount' => (string) $request->input('amount'),
                'received_at' => $request->input('received_at') !== null ? (string) $request->input('received_at') : null,
                'issued_at' => $request->input('issued_at') !== null ? (string) $request->input('issued_at') : null,
                'due_date' => (string) $request->input('due_date'),
                'issued_from_account_id' => $request->input('issued_from_account_id') !== null ? (int) $request->input('issued_from_account_id') : null,
                'allocations' => $this->allocationPayload($request),
                'notes' => $request->input('notes'),
            ],
            $request->user(),
        );

        return redirect()->route('businesses.cheques.show', [$business, $cheque]);
    }

    public function show(int $business, int $cheque): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $cheque = $this->chequeFor($business, $cheque);
        $cheque->load(['customer:id,name', 'supplier:id,name', 'endorsedSupplier:id,name', 'branch:id,name_ar', 'creator:id,name', 'depositAccount:id,name_ar,name_en', 'issuedFromAccount:id,name_ar,name_en', 'allocations']);

        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'cheque')
            ->where('source_id', (string) $cheque->getKey())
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

        $attachments = $cheque->attachments()->with('uploader:id,name')->orderByDesc('id')->get()
            ->map(fn ($row) => [
                'id' => $row->getKey(),
                'original_name' => $row->original_name,
                'mime_type' => $row->mime_type,
                'size' => $row->size,
                'uploaded_by' => $row->uploader !== null ? $row->uploader->name : null,
                'created_at' => $row->created_at->format('Y-m-d H:i'),
                'download_url' => $this->attachments->downloadUrl($row),
            ]);

        return Inertia::render('Business/Cheques/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'cheque' => $this->chequeRow($cheque),
            'allocations' => $cheque->allocations->map(fn ($row) => [
                'id' => $row->getKey(),
                'allocatable_type' => $row->allocatable_type,
                'allocatable_id' => $row->allocatable_id,
                'allocated_amount' => (string) $row->allocated_amount,
                'status' => $row->status,
            ])->all(),
            'movements' => $movements,
            'attachments' => $attachments,
            'receiptJournal' => $this->journalRow($cheque->receiptJournal),
            'settlementJournal' => $this->journalRow($cheque->settlementJournal),
            'feeJournal' => $this->journalRow($cheque->feeJournal),
            'bankAccounts' => $this->bankAccountOptions($business),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'purchaseInvoices' => $this->purchaseInvoiceOptions($business),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function deposit(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'deposit');
    }

    public function collect(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'collect');
    }

    public function bounce(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'bounce');
    }

    public function returnCheque(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'return');
    }

    public function endorse(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'endorse');
    }

    public function cancel(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'cancel');
    }

    public function clear(TransitionChequeRequest $request, int $business, int $cheque): RedirectResponse
    {
        return $this->transition($request, $business, $cheque, 'clear');
    }

    public function attach(AttachmentUploadRequest $request, int $business, int $cheque): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $cheque = $this->chequeFor($business, $cheque);

        $this->attachments->store($business, $cheque, $request->file('file'), $request->user());

        return redirect()->route('businesses.cheques.show', [$business, $cheque]);
    }

    private function transition(TransitionChequeRequest $request, int $business, int $cheque, string $transition): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $cheque = $this->chequeFor($business, $cheque);

        app(TransitionChequeAction::class)(
            $business, $cheque, $transition,
            [
                'deposit_account_id' => $request->input('deposit_account_id') !== null ? (int) $request->input('deposit_account_id') : null,
                'supplier_id' => $request->input('supplier_id') !== null ? (int) $request->input('supplier_id') : null,
                'allocations' => $this->allocationPayload($request),
                'fee_amount' => $request->input('fee_amount') !== null ? (string) $request->input('fee_amount') : null,
                'reason' => $request->input('reason'),
            ],
            $request->user(),
        );

        return redirect()->route('businesses.cheques.show', [$business, $cheque]);
    }

    private function chequeFor(Business $business, int $cheque): Cheque
    {
        return Cheque::query()
            ->where('business_id', $business->getKey())
            ->where('id', $cheque)
            ->firstOrFail();
    }

    /** @return array<int, array{invoice_id: int, amount: string}> */
    private function allocationPayload(Request $request): array
    {
        $raw = $request->input('allocations');

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(fn ($row) => [
            'invoice_id' => (int) ($row['invoice_id'] ?? 0),
            'amount' => (string) ($row['amount'] ?? '0'),
        ], $raw));
    }

    /** @return array<int, array{id: int, name_ar: string, name_en: string, currency: string, type: string}> */
    private function bankAccountOptions(Business $business): array
    {
        return CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->where('currency', $business->base_currency)
            ->where('type', CashAccount::TYPE_BANK)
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

    /** @return array<int, array{id: int, document_number: string, customer_id: int, outstanding: string}> */
    private function salesInvoiceOptions(Business $business): array
    {
        return SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->select(['id', 'document_number', 'customer_id', 'total_amount'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (SalesInvoice $invoice) => [
                'id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'customer_id' => (int) $invoice->customer_id,
                'outstanding' => $invoice->outstandingAmount(),
            ])
            ->all();
    }

    /** @return array<int, array{id: int, document_number: string, supplier_id: int, outstanding: string}> */
    private function purchaseInvoiceOptions(Business $business): array
    {
        return PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->select(['id', 'document_number', 'supplier_id', 'total_amount'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (PurchaseInvoice $invoice) => [
                'id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'supplier_id' => (int) $invoice->supplier_id,
                'outstanding' => $invoice->outstandingAmount(),
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private function chequeRow(Cheque $cheque): array
    {
        return [
            'id' => $cheque->getKey(),
            'direction' => $cheque->direction,
            'document_number' => $cheque->document_number,
            'bank_name' => $cheque->bank_name,
            'cheque_number' => $cheque->cheque_number,
            'amount' => (string) $cheque->amount,
            'currency' => $cheque->currency,
            'status' => $cheque->status,
            'received_at' => $cheque->received_at !== null ? $cheque->received_at->format('Y-m-d') : null,
            'issued_at' => $cheque->issued_at !== null ? $cheque->issued_at->format('Y-m-d') : null,
            'due_date' => $cheque->due_date->format('Y-m-d'),
            'bounce_fee_amount' => (string) $cheque->bounce_fee_amount,
            'notes' => $cheque->notes,
            'customer' => $cheque->customer !== null ? [
                'id' => $cheque->customer->getKey(),
                'name' => $cheque->customer->name,
            ] : null,
            'supplier' => $cheque->supplier !== null ? [
                'id' => $cheque->supplier->getKey(),
                'name' => $cheque->supplier->name,
            ] : null,
            'endorsed_supplier' => $cheque->endorsedSupplier !== null ? [
                'id' => $cheque->endorsedSupplier->getKey(),
                'name' => $cheque->endorsedSupplier->name,
            ] : null,
            'deposit_account' => $cheque->depositAccount !== null ? [
                'id' => $cheque->depositAccount->getKey(),
                'name_ar' => $cheque->depositAccount->name_ar,
                'name_en' => $cheque->depositAccount->name_en,
            ] : null,
            'issued_from_account' => $cheque->issuedFromAccount !== null ? [
                'id' => $cheque->issuedFromAccount->getKey(),
                'name_ar' => $cheque->issuedFromAccount->name_ar,
                'name_en' => $cheque->issuedFromAccount->name_en,
            ] : null,
            'branch' => $cheque->branch !== null ? [
                'id' => $cheque->branch->getKey(),
                'name_ar' => $cheque->branch->name_ar,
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
        abort_unless($this->permissions->userCan($this->user(), $business, 'cheques.view'), 403);
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless($this->canManage($business), 403);
    }

    private function canManage(Business $business): bool
    {
        return $this->permissions->userCan($this->user(), $business, 'cheques.manage');
    }
}
