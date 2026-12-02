<?php

declare(strict_types=1);

namespace App\Modules\Payments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Payments\Actions\AllocateUnappliedCreditAction;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Requests\StorePaymentRequest;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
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

        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->with(['splits.method', 'splits.account'])
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/Payments/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'payments' => $payments->through(fn (Payment $payment) => $this->paymentData($payment)),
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

        if ($partyType === 'supplier' && is_numeric($partyId)) {
            foreach (AllocatableDocumentRegistry::listForParty($business, 'supplier', (int) $partyId) as $document) {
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
                ->get(['id', 'name_ar', 'name_en', 'type', 'branch_id']),
            'prefill' => [
                'payment_type' => 'payment',
                'party_type' => $partyType === 'supplier' ? 'supplier' : null,
                'party_id' => is_numeric($partyId) ? (int) $partyId : null,
                'allocatable_type' => $prefillType === 'purchase_invoice' ? 'purchase_invoice' : null,
                'allocatable_id' => is_numeric($prefillId) ? (int) $prefillId : null,
            ],
            'allocatableDocuments' => $documents,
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
                'party_id' => $data['party_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'total_amount' => (string) $data['total_amount'],
                'currency' => $data['currency'] ?? null,
                'notes' => $data['notes'] ?? null,
                'refunds_payment_id' => $data['refunds_payment_id'] ?? null,
            ],
            $data['splits'],
            $data['allocations'],
            $data['idempotency_key'],
            $request->user(),
        );

        return redirect()
            ->route('businesses.payments.show', ['business' => $business->getKey(), 'payment' => $payment->getKey()])
            ->with('status', trans('payments.payment_recorded'));
    }

    public function show(int $business, int $payment): Response
    {
        $business = $this->accessibleBusiness($business);
        $payment = $this->paymentFor($business, $payment);
        Gate::authorize('view', [Payment::class, $business, $payment]);

        $payment->loadMissing(['splits.method', 'splits.account', 'allocations']);

        return Inertia::render('Business/Payments/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'payment' => $this->paymentData($payment),
            'canReverse' => Gate::allows('reverse', [Payment::class, $business, $payment]),
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, request()->user(), 'payment', $payment->getKey()),
        ]);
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
