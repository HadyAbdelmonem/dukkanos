<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Tax\Actions\ClaimWithholdingAction;
use App\Modules\Tax\Actions\RemitWithholdingAction;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Modules\Tax\Models\WithholdingRemittance;
use App\Modules\Tax\Models\WithholdingRule;
use App\Modules\Tax\Requests\RemitWithholdingRequest;
use App\Modules\Tax\Requests\UpdateWithholdingCertificateRequest;
use App\Modules\Tax\Services\WithholdingCalculator;
use App\Modules\Tax\Services\WithholdingService;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Withholding deductions (F13.2): one deduction per payment,
 * with the certificate reference and the remittance/claim
 * lifecycle. The tax-credit balance is the GL balance of the
 * withholding receivable account; the payable balance is the
 * GL balance of the withholding payable account. Everything
 * here is `tax.manage` (owner/manager/accountant).
 */
final class WithholdingDeductionController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $search = trim((string) $request->query('search', ''));
        $direction = (string) $request->query('direction', '');
        $status = (string) $request->query('status', '');
        $periodStart = (string) $request->query('period_start', '');
        $directions = [WithholdingDeduction::DIRECTION_PAYABLE, WithholdingDeduction::DIRECTION_RECEIVABLE];
        $statuses = [
            WithholdingDeduction::STATUS_PENDING,
            WithholdingDeduction::STATUS_REMITTED,
            WithholdingDeduction::STATUS_CLAIMED,
            WithholdingDeduction::STATUS_REVERSED,
        ];
        $validPeriod = preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodStart) === 1;

        // Party search resolves names to ids per party type;
        // the certificate number and the payment document
        // number are searched directly.
        $customerIds = $search === '' ? [] : Customer::query()
            ->where('business_id', $businessModel->getKey())
            ->where('name', 'like', '%'.$search.'%')
            ->pluck('id')->all();
        $supplierIds = $search === '' ? [] : Supplier::query()
            ->where('business_id', $businessModel->getKey())
            ->where('name', 'like', '%'.$search.'%')
            ->pluck('id')->all();

        $deductions = WithholdingDeduction::query()
            ->where('business_id', $businessModel->getKey())
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search, $customerIds, $supplierIds): void {
                $inner->where('certificate_number', 'like', '%'.$search.'%')
                    ->orWhere(fn ($party) => $party->where('party_type', 'customer')->whereIn('party_id', $customerIds))
                    ->orWhere(fn ($party) => $party->where('party_type', 'supplier')->whereIn('party_id', $supplierIds))
                    ->orWhereHas('payment', fn ($payment) => $payment->where('document_number', 'like', '%'.$search.'%'));
            }))
            ->when(in_array($direction, $directions, true), fn ($query) => $query->where('direction', $direction))
            ->when(in_array($status, $statuses, true), fn ($query) => $query->where('status', $status))
            ->when($validPeriod, fn ($query) => $query->whereDate('period_start', $periodStart))
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'deductions_page')
            ->withQueryString();

        $deductions->through(fn (WithholdingDeduction $deduction): array => $this->deductionPayload($deduction));

        $remittances = WithholdingRemittance::query()
            ->where('business_id', $businessModel->getKey())
            ->when($validPeriod, fn ($query) => $query->whereDate('period_start', $periodStart))
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'remittances_page')
            ->withQueryString();

        $remittances->through(fn (WithholdingRemittance $remittance): array => [
            'id' => $remittance->getKey(),
            'period_start' => $remittance->period_start->format('Y-m-d'),
            'total_amount' => (string) $remittance->total_amount,
            'remitted_at' => $remittance->remitted_at->toIso8601String(),
        ]);

        $cashAccounts = $businessModel->cashAccounts()
            ->where('status', 'active')
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en', 'type', 'currency'])
            ->map(fn (CashAccount $account): array => [
                'id' => $account->getKey(),
                'name' => $account->name_ar.' / '.$account->name_en,
                'type' => $account->type,
                'currency' => $account->currency,
            ])
            ->all();

        return Inertia::render('Business/Tax/Withholding/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'summary' => app(WithholdingService::class)->summary($businessModel),
            'deductions' => $deductions,
            'remittances' => $remittances,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'direction' => in_array($direction, $directions, true) ? $direction : null,
                'status' => in_array($status, $statuses, true) ? $status : null,
                'period_start' => $validPeriod ? $periodStart : null,
            ],
            'directions' => $directions,
            'statuses' => $statuses,
            'cashAccounts' => $cashAccounts,
            'currentQuarter' => app(WithholdingCalculator::class)->quarterStart(CarbonImmutable::now())->format('Y-m-d'),
            'categories' => WithholdingRule::CATEGORIES,
        ]);
    }

    public function show(int $business, int $deduction): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $deductionModel = WithholdingDeduction::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($deduction);

        return Inertia::render('Business/Tax/Withholding/Show', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'deduction' => $this->deductionPayload($deductionModel),
        ]);
    }

    public function updateCertificate(int $business, int $deduction, UpdateWithholdingCertificateRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $deductionModel = WithholdingDeduction::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($deduction);

        $validated = $request->validated();

        $deductionModel->update([
            'certificate_number' => $validated['certificate_number'] ?? null,
            'certificate_date' => isset($validated['certificate_date']) ? CarbonImmutable::parse($validated['certificate_date'])->format('Y-m-d') : null,
        ]);

        AuditLogger::record('tax.withholding_certificate_recorded', $deductionModel, [
            'certificate_number' => $validated['certificate_number'] ?? null,
        ], $this->user(), (int) $businessModel->getKey());

        return redirect()->route('businesses.withholding-deductions.show', [$businessModel, $deductionModel])
            ->with('success', trans('withholding.certificate_recorded'));
    }

    public function remit(int $business, RemitWithholdingRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $validated = $request->validated();
        $cashAccount = $businessModel->cashAccounts()->findOrFail((int) $validated['cash_account_id']);

        app(RemitWithholdingAction::class)(
            $businessModel,
            CarbonImmutable::parse($validated['period_start'])->startOfQuarter()->startOfDay(),
            $cashAccount,
            $this->user(),
        );

        return redirect()->route('businesses.withholding-deductions.index', $businessModel)
            ->with('success', trans('withholding.remitted'));
    }

    public function claim(int $business, int $deduction): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        $deductionModel = WithholdingDeduction::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($deduction);

        app(ClaimWithholdingAction::class)($businessModel, $deductionModel, $this->user());

        return redirect()->route('businesses.withholding-deductions.show', [$businessModel, $deductionModel])
            ->with('success', trans('withholding.claimed'));
    }

    /** @return array<string, mixed> */
    private function deductionPayload(WithholdingDeduction $deduction): array
    {
        $payment = $deduction->payment;

        return [
            'id' => $deduction->getKey(),
            'direction' => $deduction->direction,
            'party_type' => $deduction->party_type,
            'party_name' => $this->partyName($deduction),
            'payment_document_number' => $payment?->document_number,
            'payment_type' => $payment?->payment_type,
            'category' => $deduction->category,
            'rate' => (string) $deduction->rate,
            'base_amount' => (string) $deduction->base_amount,
            'withheld_amount' => (string) $deduction->withheld_amount,
            'certificate_number' => $deduction->certificate_number,
            'certificate_date' => $deduction->certificate_date?->format('Y-m-d'),
            'status' => $deduction->status,
            'period_start' => $deduction->period_start->format('Y-m-d'),
            'remitted_at' => $deduction->remitted_at?->toIso8601String(),
            'claimed_at' => $deduction->claimed_at?->toIso8601String(),
            'created_at' => $deduction->created_at->toIso8601String(),
        ];
    }

    private function partyName(WithholdingDeduction $deduction): ?string
    {
        $businessId = (int) $deduction->business_id;

        if ($deduction->party_type === 'customer') {
            return Customer::query()->where('business_id', $businessId)->where('id', $deduction->party_id)->value('name');
        }

        return Supplier::query()->where('business_id', $businessId)->where('id', $deduction->party_id)->value('name');
    }

    private function authorizeTax(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'tax.manage'),
            403,
        );
    }
}
