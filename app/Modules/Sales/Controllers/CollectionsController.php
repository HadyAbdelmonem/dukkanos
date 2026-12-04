<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use App\Modules\Sales\Actions\CancelCollectionPromiseAction;
use App\Modules\Sales\Actions\EvaluateCollectionPromisesAction;
use App\Modules\Sales\Actions\MarkCollectionReminderClickedAction;
use App\Modules\Sales\Actions\RecordCollectionNoteAction;
use App\Modules\Sales\Actions\RecordCollectionPromiseAction;
use App\Modules\Sales\Actions\RecordCollectionReminderAction;
use App\Modules\Sales\Models\CollectionNote;
use App\Modules\Sales\Models\CollectionPromise;
use App\Modules\Sales\Models\CollectionReminder;
use App\Modules\Sales\Requests\StoreCollectionNoteRequest;
use App\Modules\Sales\Requests\StoreCollectionPromiseRequest;
use App\Modules\Sales\Requests\StoreCollectionReminderRequest;
use App\Modules\Sales\Services\CollectionAgingService;
use App\Modules\Sales\Services\CollectionReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Collections (F9.6, E9.9/E9.10): the overdue worklist over the
 * existing receivables ledger, promises to pay, the call log,
 * and reminder history. Nothing here posts a journal or moves
 * cash — the only enforcement touch is the days-block rule
 * inside CreditControlService, which the post action already
 * runs. Promise statuses are evaluated on every load, so the
 * list a user sees is never stale.
 */
final class CollectionsController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly CollectionAgingService $aging,
    ) {}

    public function index(Request $request, int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $today = CarbonImmutable::now($business->timezone);

        app(EvaluateCollectionPromisesAction::class)($business, $this->user());

        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $salespersonId = $request->filled('salesperson_id') ? (int) $request->input('salesperson_id') : null;
        $groupId = $request->filled('group_id') ? (int) $request->input('group_id') : null;
        $minAgeDays = $request->filled('min_age_days') ? (int) $request->input('min_age_days') : null;

        $rows = $this->aging->overdueRows($business, $today, $branchId, $salespersonId, $groupId, $minAgeDays);
        $buckets = $this->aging->overdueByAgeReport($business, $today);

        $salespeople = User::query()
            ->whereIn('id', function ($query) use ($business) {
                $query->select('salesperson_id')->from('sales_invoices')
                    ->where('business_id', $business->getKey())
                    ->whereNotNull('salesperson_id');
            })
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get();

        return Inertia::render('Business/Collections/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'rows' => $rows,
            'buckets' => $buckets,
            'filters' => $request->only(['branch_id', 'salesperson_id', 'group_id', 'min_age_days']),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'salespeople' => $salespeople,
            'groups' => CustomerGroup::query()->where('business_id', $business->getKey())->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function show(Request $request, int $business, int $customer): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $today = CarbonImmutable::now($businessModel->timezone);

        app(EvaluateCollectionPromisesAction::class)($businessModel, $this->user());

        $customerModel = Customer::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $customer)
            ->firstOrFail();

        $rows = $this->aging->overdueRows($businessModel, $today);
        $row = null;

        foreach ($rows as $candidate) {
            if ($candidate['customer_id'] === (int) $customerModel->getKey()) {
                $row = $candidate;
                break;
            }
        }

        $reminders = CollectionReminder::query()
            ->where('business_id', $businessModel->getKey())
            ->where('customer_id', $customerModel->getKey())
            ->orderByDesc('id')
            ->get();

        $reminderService = app(CollectionReminderService::class);
        $reminderRows = $reminders->map(function (CollectionReminder $reminder) use ($customerModel, $reminderService) {
            $row = $reminder->toArray();
            $row['whatsapp_url'] = $reminder->channel === CollectionReminder::CHANNEL_WHATSAPP
                && $reminder->status === CollectionReminder::STATUS_PENDING
                ? $reminderService->whatsappUrl($customerModel, (string) $reminder->rendered_text)
                : null;

            return $row;
        })->all();

        return Inertia::render('Business/Collections/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'customer' => $customerModel,
            'overdue' => $row,
            'outstanding' => $this->aging->customerOutstanding($businessModel, $customerModel),
            'promises' => CollectionPromise::query()
                ->where('business_id', $businessModel->getKey())
                ->where('customer_id', $customerModel->getKey())
                ->orderByDesc('promised_date')
                ->orderByDesc('id')
                ->get(),
            'notes' => CollectionNote::query()
                ->where('business_id', $businessModel->getKey())
                ->where('customer_id', $customerModel->getKey())
                ->orderByDesc('id')
                ->get(),
            'reminders' => $reminderRows,
            'canManage' => $this->canManage($businessModel),
        ]);
    }

    public function reports(Request $request, int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $today = CarbonImmutable::now($businessModel->timezone);
        $from = $request->filled('from') ? (string) $request->input('from') : null;
        $to = $request->filled('to') ? (string) $request->input('to') : null;

        return Inertia::render('Business/Collections/Reports', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'overdueByAge' => $this->aging->overdueByAgeReport($businessModel, $today),
            'effectiveness' => $this->aging->effectivenessReport($businessModel, $from, $to),
            'promises' => CollectionPromise::query()
                ->where('business_id', $businessModel->getKey())
                ->whereIn('status', [CollectionPromise::STATUS_KEPT, CollectionPromise::STATUS_BROKEN])
                ->with('customer:id,name')
                ->orderByDesc('resolved_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
            'filters' => $request->only(['from', 'to']),
        ]);
    }

    public function storePromise(StoreCollectionPromiseRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $promise = app(RecordCollectionPromiseAction::class)(
            $businessModel,
            [
                'customer_id' => (int) $request->input('customer_id'),
                'sales_invoice_id' => $request->input('sales_invoice_id') !== null ? (int) $request->input('sales_invoice_id') : null,
                'amount' => (string) $request->input('amount'),
                'promised_date' => (string) $request->input('promised_date'),
                'note' => $request->input('note') !== null ? (string) $request->input('note') : null,
            ],
            $this->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['promise' => $promise], 201);
        }

        return redirect()->route('businesses.collections.show', ['business' => $businessModel->getKey(), 'customer' => $promise->customer_id]);
    }

    public function cancelPromise(Request $request, int $business, int $promise): RedirectResponse|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $promiseModel = CollectionPromise::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $promise)
            ->firstOrFail();

        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $cancelled = app(CancelCollectionPromiseAction::class)(
            $businessModel,
            $promiseModel,
            ['reason' => (string) $validated['reason']],
            $this->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['promise' => $cancelled]);
        }

        return redirect()->route('businesses.collections.show', ['business' => $businessModel->getKey(), 'customer' => $cancelled->customer_id]);
    }

    public function storeNote(StoreCollectionNoteRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $note = app(RecordCollectionNoteAction::class)(
            $businessModel,
            [
                'customer_id' => (int) $request->input('customer_id'),
                'sales_invoice_id' => $request->input('sales_invoice_id') !== null ? (int) $request->input('sales_invoice_id') : null,
                'type' => (string) $request->input('type'),
                'note' => (string) $request->input('note'),
                'outcome' => (string) $request->input('outcome'),
            ],
            $this->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['note' => $note], 201);
        }

        return redirect()->route('businesses.collections.show', ['business' => $businessModel->getKey(), 'customer' => $note->customer_id]);
    }

    public function storeReminder(StoreCollectionReminderRequest $request, int $business): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        /** @var array{reminder: CollectionReminder, whatsapp_url: string|null} $result */
        $result = app(RecordCollectionReminderAction::class)(
            $businessModel,
            [
                'customer_id' => (int) $request->input('customer_id'),
                'sales_invoice_id' => $request->input('sales_invoice_id') !== null ? (int) $request->input('sales_invoice_id') : null,
                'channel' => (string) $request->input('channel'),
                'template_key' => (string) $request->input('template_key'),
            ],
            $this->user(),
        );

        return response()->json([
            'reminder' => $result['reminder'],
            'whatsapp_url' => $result['whatsapp_url'],
        ], 201);
    }

    public function clicked(Request $request, int $business, int $reminder): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $reminderModel = CollectionReminder::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $reminder)
            ->firstOrFail();

        $clicked = app(MarkCollectionReminderClickedAction::class)(
            $businessModel,
            $reminderModel,
            $this->user(),
        );

        return response()->json(['reminder' => $clicked]);
    }

    private function authorizeView(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'collections.view'), 403);
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless($this->canManage($business), 403);
    }

    private function canManage(Business $business): bool
    {
        return $this->permissions->userCan($this->user(), $business, 'collections.manage');
    }
}
