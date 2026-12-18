<?php

declare(strict_types=1);

namespace App\Modules\Payments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Fx\Support\Currencies;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\AllocateUnappliedCreditAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Requests\StorePaymentRequest;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Tax\Models\WithholdingRule;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payments (F5.6): record a receipt/payment,
 * allocate its unapplied credit, reverse it.
 * The policy gates every split account
 * (F2.9 per-account permissions); the action
 * enforces the business rules. Route params
 * stay ints (the tenant middleware casts
 * them) and the business is resolved here.
 */
final class PaymentsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [Payment::class, $business]);

        // Batch D: search + type/party/status/period/account
        // filters (the list had none). Period filters on the
        // payment date, falling back to the recording date for
        // rows that predate the column.
        $query = Payment::query()
            ->where('business_id', $business->getKey())
            ->with(['splits.method', 'splits.account', 'allocations']);

        $search = trim((string) request()->query('search', ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search): void {
                $sub->where('document_number', 'like', '%'.$search.'%')
                    ->orWhereHas('splits', fn ($split) => $split->where('external_reference', 'like', '%'.$search.'%'));
            });
        }

        $type = request()->query('payment_type');
        if (in_array($type, [Payment::TYPE_RECEIPT, Payment::TYPE_PAYMENT], true)) {
            $query->where('payment_type', $type);
        }

        $status = request()->query('status');
        if (in_array($status, [Payment::STATUS_POSTED, Payment::STATUS_REVERSED], true)) {
            $query->where('status', $status);
        }

        $partyType = request()->query('party_type');
        if (in_array($partyType, ['customer', 'supplier'], true)) {
            $query->where('party_type', $partyType);
            if (is_numeric(request()->query('party_id'))) {
                $query->where('party_id', (int) request()->query('party_id'));
            }
        }

        if (is_numeric(request()->query('cash_account_id'))) {
            $accountId = (int) request()->query('cash_account_id');
            $query->whereHas('splits', fn ($split) => $split->where('cash_account_id', $accountId));
        }

        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $value = request()->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $query->whereRaw('COALESCE(payment_date, DATE(created_at)) '.$operator.' ?', [$value]);
            }
        }

        $payments = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return Inertia::render('Business/Payments/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'payments' => $payments->through(fn (Payment $payment) => $this->paymentData($payment)),
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'payment_type' => is_string($type) ? $type : null,
                'status' => is_string($status) ? $status : null,
                'party_type' => is_string($partyType) ? $partyType : null,
                'party_id' => is_numeric(request()->query('party_id')) ? (int) request()->query('party_id') : null,
                'cash_account_id' => is_numeric(request()->query('cash_account_id')) ? (int) request()->query('cash_account_id') : null,
                'date_from' => request()->query('date_from'),
                'date_to' => request()->query('date_to'),
            ],
            'customers' => Customer::query()->where('business_id', $business->getKey())->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->orderBy('name')->get(['id', 'name']),
            'accounts' => CashAccount::query()->where('business_id', $business->getKey())->orderBy('name_ar')->get(['id', 'name_ar', 'name_en']),
            'canCreate' => Gate::allows('create', [Payment::class, $business]),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('create', [Payment::class, $business]);

        // F7.4 prefill: the invoice show page
        // opens this form with the supplier +
        // the invoice to pay. The outstanding
        // amounts are resolved server-side
        // (never from the client).
        $partyType = request()->query('party_type');
        $partyId = request()->query('party_id');
        $prefillType = request()->query('allocatable_type');
        $prefillId = request()->query('allocatable_id');

        $documents = [];

        if (in_array($partyType, ['customer', 'supplier'], true) && is_numeric($partyId)) {
            foreach (AllocatableDocumentRegistry::listForParty($business, $partyType, (int) $partyId) as $document) {
                $resolved = AllocatableDocumentRegistry::resolve($business, $document['type'], $document['id']);

                if ($resolved === null || ! BigDecimal::of($resolved['outstanding'])->isPositive()) {
                    continue;
                }

                $documents[] = [
                    'type' => $document['type'],
                    'id' => $document['id'],
                    'document_number' => $document['document_number'],
                    'total' => $document['total'],
                    'outstanding' => $resolved['outstanding'],
                ];
            }
        }

        return Inertia::render('Business/Payments/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'methods' => PaymentMethod::query()
                ->where('business_id', $business->getKey())
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name_ar', 'name_en', 'requires_reference', 'split_eligible', 'is_manual_entry']),
            'accounts' => CashAccount::query()
                ->where('business_id', $business->getKey())
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'name_en', 'type', 'branch_id', 'currency']),
            'currencies' => Currencies::all(),
            'baseCurrency' => $business->base_currency,
            // The party is picked from a list, not typed by id:
            // active customers and suppliers, ordered by name.
            'customers' => Customer::query()
                ->where('business_id', $business->getKey())
                ->where('status', Customer::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name']),
            'suppliers' => Supplier::query()
                ->where('business_id', $business->getKey())
                ->where('status', Supplier::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name']),
            'branches' => Branch::query()
                ->where('business_id', $business->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar']),
            'prefill' => [
                'payment_type' => request()->query('payment_type') === 'receipt' ? 'receipt' : 'payment',
                'party_type' => in_array($partyType, ['customer', 'supplier'], true) ? $partyType : null,
                'party_id' => is_numeric($partyId) ? (int) $partyId : null,
                'allocatable_type' => $prefillType === 'purchase_invoice' ? 'purchase_invoice' : null,
                'allocatable_id' => is_numeric($prefillId) ? (int) $prefillId : null,
            ],
            'allocatableDocuments' => $documents,
            'withholdingRules' => WithholdingRule::query()
                ->where('business_id', $business->getKey())
                ->where('is_active', true)
                ->orderBy('category')
                ->orderByDesc('effective_from')
                ->get(['id', 'category', 'rate', 'effective_from', 'effective_to', 'minimum_amount'])
                ->map(fn (WithholdingRule $rule): array => [
                    'id' => $rule->getKey(),
                    'category' => $rule->category,
                    'rate' => (string) $rule->rate,
                    'effective_from' => $rule->effective_from->format('Y-m-d'),
                    'effective_to' => $rule->effective_to?->format('Y-m-d'),
                    'minimum_amount' => (string) $rule->minimum_amount,
                ])
                ->all(),
        ]);
    }

    public function store(int $business, StorePaymentRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $data = $request->validated();

        $accountIds = array_values(array_unique(array_map(fn (array $split) => (int) $split['cash_account_id'], $data['splits'])));

        $permission = $data['payment_type'] === Payment::TYPE_RECEIPT ? 'createReceipt' : 'createPayment';
        Gate::authorize($permission, [Payment::class, $business, $accountIds]);

        $payment = app(RecordPaymentAction::class)(
            $business,
            [
                'payment_type' => $data['payment_type'],
                'party_type' => $data['party_type'] ?? null,
                // Boundary cast (v3 item 6): the `integer`
                // rule accepts numeric strings without
                // casting, so a form-encoded "1" must become
                // an int before it reaches a typed (?int)
                // parameter downstream.
                'party_id' => ($data['party_id'] ?? null) !== null ? (int) $data['party_id'] : null,
                'branch_id' => ($data['branch_id'] ?? null) !== null ? (int) $data['branch_id'] : null,
                'payment_date' => $data['payment_date'] ?? null,
                'total_amount' => (string) $data['total_amount'],
                'currency' => $data['currency'] ?? null,
                'notes' => $data['notes'] ?? null,
                'refunds_payment_id' => ($data['refunds_payment_id'] ?? null) !== null ? (int) $data['refunds_payment_id'] : null,
            ],
            array_map(fn (array $split): array => [
                'payment_method_id' => (int) $split['payment_method_id'],
                'cash_account_id' => (int) $split['cash_account_id'],
                'amount' => $split['amount'],
                'external_reference' => $split['external_reference'] ?? null,
            ], $data['splits']),
            array_map(fn (array $allocation): array => [
                'allocatable_type' => $allocation['allocatable_type'],
                'allocatable_id' => is_numeric($allocation['allocatable_id']) ? (int) $allocation['allocatable_id'] : $allocation['allocatable_id'],
                'allocated_amount' => $allocation['allocated_amount'],
            ], $data['allocations']),
            $data['idempotency_key'],
            $request->user(),
            isset($data['withholding']) ? [
                'rule_id' => isset($data['withholding']['rule_id']) ? (int) $data['withholding']['rule_id'] : null,
                'base_amount' => $data['withholding']['base_amount'] ?? null,
            ] : null,
        );

        return redirect()
            ->route('businesses.payments.show', ['business' => $business->getKey(), 'payment' => $payment->getKey()])
            ->with('status', trans('payments.payment_recorded'));
    }

    /**
     * The payment receipt / voucher on the shared printed-document layout.
     */
    public function receipt(int $business, int $payment): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $paymentModel = $this->paymentFor($businessModel, $payment);

        Gate::authorize('view', [Payment::class, $businessModel, $paymentModel]);

        $paymentModel->loadMissing(['splits.method', 'splits.account', 'allocations']);

        $party = match ((string) $paymentModel->party_type) {
            'customer' => \App\Modules\Parties\Models\Customer::query()->where('business_id', $businessModel->getKey())->find($paymentModel->party_id),
            'supplier' => \App\Modules\Parties\Models\Supplier::query()->where('business_id', $businessModel->getKey())->find($paymentModel->party_id),
            default => null,
        };

        $rows = [];

        foreach ($paymentModel->allocations as $allocation) {
            $document = match ((string) $allocation->allocatable_type) {
                'sales_invoice' => \Illuminate\Support\Facades\DB::table('sales_invoices')->where('id', $allocation->allocatable_id)->first(),
                'purchase_invoice' => \Illuminate\Support\Facades\DB::table('purchase_invoices')->where('id', $allocation->allocatable_id)->first(),
                default => null,
            };

            $rows[] = [
                'document' => $document->document_number ?? (string) $allocation->allocatable_type,
                'amount' => (float) $allocation->allocated_amount,
            ];
        }

        $methodNames = $paymentModel->splits
            ->map(fn ($split) => $split->method?->name_ar ?? $split->method?->name)
            ->filter()
            ->unique()
            ->implode('، ');

        $html = view('payments.receipt', [
            'business' => $businessModel,
            'payment' => $paymentModel,
            'partyName' => $party?->name ?? '—',
            'partyPhone' => $party?->phone ?? null,
            'rows' => $rows,
            'methodNames' => $methodNames,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => (float) $paymentModel->total_amount,
        ])->render();

        $path = app(\App\Modules\Business\Services\DocumentPdfService::class)->render($html);

        return response()
            ->download($path, $paymentModel->document_number.'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }
    public function show(int $business, int $payment): Response
    {
        $business = $this->accessibleBusiness($business);
        $payment = $this->paymentFor($business, $payment);
        Gate::authorize('view', [Payment::class, $business, $payment]);

        $payment->loadMissing(['splits.method', 'splits.account', 'allocations']);

        // F14.3: the realized FX journal for this payment, when
        // the settlement priced a foreign invoice at a different
        // rate than its stored rate.
        $realizedJournal = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'fx_realized')
            ->where('source_id', $payment->getKey())
            ->first();

        $realizedFxJournal = null;

        if ($realizedJournal !== null) {
            $realizedFxJournal = [
                'id' => $realizedJournal->getKey(),
                'document_number' => $realizedJournal->document_number,
                'amount' => (string) $realizedJournal->lines->sum(fn ($line) => BigDecimal::of((string) $line->debit)),
                'baseCurrency' => $business->base_currency,
            ];
        }

        return Inertia::render('Business/Payments/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'attribution' => AttributionPresenter::for($payment, $business),
            'payment' => $this->paymentData($payment),
            'realizedFxJournal' => $realizedFxJournal,
            'canReverse' => Gate::allows('reverse', [Payment::class, $business, $payment]),
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, request()->user(), 'payment', $payment->getKey()),
            // F12.4: the attachments section (upload gated on
            // attachments.upload, delete on attachments.delete).
            'attachments' => $payment->attachments()->with('uploader:id,name')->orderByDesc('id')->get(['id', 'original_name', 'size', 'created_at', 'uploaded_by'])->all(),
            'canUpload' => Gate::allows('upload', [Attachment::class, $business]),
            'canDelete' => Gate::allows('deleteAny', [Attachment::class, $business]),
        ]);
    }

    /**
     * Attach a file to a payment (F12.4): the receipt photo,
     * the bank slip, the transfer confirmation. Payments are
     * immutable (no `update` gate), so the upload permission
     * is the control; the payment itself must be viewable
     * (checked in `paymentFor`'s tenant scope + the view
     * gate below).
     */
    public function attach(AttachmentUploadRequest $request, int $business, int $payment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $payment = $this->paymentFor($business, $payment);

        Gate::authorize('view', [Payment::class, $business, $payment]);
        Gate::authorize('upload', [Attachment::class, $business]);

        app(AttachmentService::class)->store($business, $payment, $request->file('file'), $request->user());

        return redirect()->route('businesses.payments.show', [$business, $payment]);
    }

    public function destroyAttachment(int $business, int $payment, int $attachment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $payment = $this->paymentFor($business, $payment);

        Gate::authorize('view', [Payment::class, $business, $payment]);

        $row = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', Payment::class)
            ->where('attachable_id', $payment->getKey())
            ->findOrFail($attachment);

        Gate::authorize('delete', $row);

        app(AttachmentService::class)->delete($row, request()->user());

        return redirect()->route('businesses.payments.show', [$business, $payment]);
    }

    public function reverse(int $business, int $payment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $payment = $this->paymentFor($business, $payment);
        Gate::authorize('reverse', [Payment::class, $business, $payment]);

        $reversal = app(ReversePaymentAction::class)($business, $payment, request()->user());

        return redirect()
            ->route('businesses.payments.show', ['business' => $business->getKey(), 'payment' => $reversal->getKey()])
            ->with('status', trans('payments.payment_reversed'));
    }

    public function allocate(int $business, int $payment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $payment = $this->paymentFor($business, $payment);
        Gate::authorize('view', [Payment::class, $business, $payment]);

        $data = request()->validate([
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.allocatable_type' => ['required', 'string', 'max:64'],
            'allocations.*.allocatable_id' => ['required'],
            'allocations.*.allocated_amount' => ['required', 'numeric', 'gt:0'],
        ]);

        app(AllocateUnappliedCreditAction::class)($business, $payment, $data['allocations'], request()->user());

        return redirect()
            ->route('businesses.payments.show', ['business' => $business->getKey(), 'payment' => $payment->getKey()])
            ->with('status', trans('payments.credit_allocated'));
    }

    private function paymentFor(Business $business, int $paymentId): Payment
    {
        return Payment::query()
            ->where('business_id', $business->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function paymentData(Payment $payment): array
    {
        return [
            'id' => $payment->getKey(),
            'document_number' => $payment->document_number,
            'payment_date' => $payment->payment_date?->format('Y-m-d'),
            'branch_id' => $payment->branch_id,
            'payment_type' => $payment->payment_type,
            'party_type' => $payment->party_type,
            'party_id' => $payment->party_id,
            'total_amount' => $payment->total_amount,
            'currency' => $payment->currency,
            'status' => $payment->status,
            'has_duplicate_reference' => $payment->has_duplicate_reference,
            'unapplied_amount' => $payment->unappliedAmount(),
            'reverses_payment_id' => $payment->reverses_payment_id,
            'reversed_by_id' => $payment->reversed_by_id,
            'splits' => $payment->splits->map(fn ($split) => [
                'method_code' => $split->method->code,
                'method_name_ar' => $split->method->name_ar,
                'account_name_ar' => $split->account->name_ar,
                'amount' => $split->amount,
                'external_reference' => $split->external_reference,
                'verification_status' => $split->verification_status,
            ])->all(),
            'allocations' => $payment->allocations->map(fn ($allocation) => [
                'allocatable_type' => $allocation->allocatable_type,
                'allocatable_id' => $allocation->allocatable_id,
                'allocated_amount' => $allocation->allocated_amount,
                'status' => $allocation->status,
            ])->all(),
        ];
    }
}
