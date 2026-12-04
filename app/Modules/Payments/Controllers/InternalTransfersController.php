<?php

declare(strict_types=1);

namespace App\Modules\Payments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Payments\Actions\ApproveInternalTransferAction;
use App\Modules\Payments\Actions\ConfirmInternalTransferReceiptAction;
use App\Modules\Payments\Actions\CreateInternalTransferAction;
use App\Modules\Payments\Actions\DispatchInternalTransferAction;
use App\Modules\Payments\Actions\ReverseInternalTransferAction;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Requests\StoreInternalTransferRequest;
use App\Shared\Audit\AuditLogger;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Internal transfers (F5.8). Route params
 * are ints (the F5.6 pattern — a Business
 * type-hint makes route-model binding
 * resolve the model before the tenant
 * middleware casts the route param).
 */
final class InternalTransfersController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [InternalTransfer::class, $business]);

        $transfers = InternalTransfer::query()
            ->where('business_id', $business->getKey())
            ->with(['fromAccount', 'toAccount'])
            ->orderByDesc('id')
            ->paginate(15);

        $rows = $transfers->getCollection()->map(fn (InternalTransfer $transfer): array => [
            'id' => $transfer->getKey(),
            'transfer_number' => $transfer->transfer_number,
            'from_account' => $transfer->fromAccount->name_ar,
            'to_account' => $transfer->toAccount->name_ar,
            'amount' => $transfer->amount,
            'fee_amount' => $transfer->fee_amount,
            'currency' => $transfer->currency,
            'in_transit' => $transfer->in_transit,
            'status' => $transfer->status,
        ]);

        $transfers->setCollection($rows);

        return Inertia::render('Business/InternalTransfers/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'transfers' => $transfers,
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en', 'type', 'currency']);

        return Inertia::render('Business/InternalTransfers/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'accounts' => $accounts,
        ]);
    }

    public function store(StoreInternalTransferRequest $request, int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $data = $request->validated();

        Gate::authorize('create', [InternalTransfer::class, $business, (int) $data['from_account_id'], (int) $data['to_account_id']]);

        $transfer = app(CreateInternalTransferAction::class)($business, [
            'from_account_id' => (int) $data['from_account_id'],
            'to_account_id' => (int) $data['to_account_id'],
            'amount' => (string) $data['amount'],
            'fee_amount' => isset($data['fee_amount']) ? (string) $data['fee_amount'] : null,
            'currency' => $data['currency'] ?? null,
            'in_transit' => (bool) ($data['in_transit'] ?? false),
            'branch_id' => $data['branch_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], $request->user());

        AuditLogger::record('internal_transfers.created', $transfer, [
            'transfer_number' => $transfer->transfer_number,
            'amount' => $transfer->amount,
        ]);

        return redirect()->route('businesses.internal-transfers.show', [
            'business' => $business->getKey(),
            'transfer' => $transfer->getKey(),
        ]);
    }

    public function show(int $business, int $transfer): Response
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('view', $transfer);

        return Inertia::render('Business/InternalTransfers/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'transfer' => [
                'id' => $transfer->getKey(),
                'transfer_number' => $transfer->transfer_number,
                'from_account' => $transfer->fromAccount->name_ar,
                'to_account' => $transfer->toAccount->name_ar,
                'amount' => $transfer->amount,
                'fee_amount' => $transfer->fee_amount,
                'currency' => $transfer->currency,
                'in_transit' => $transfer->in_transit,
                'status' => $transfer->status,
                'dispatched_at' => $transfer->dispatched_at?->toDateTimeString(),
                'received_at' => $transfer->received_at?->toDateTimeString(),
                'notes' => $transfer->notes,
            ],
            'linkedRecords' => app(LinkedRecordsService::class)->forRecordOrNull($business, request()->user(), 'internal_transfer', $transfer->getKey()),
            // F12.4: the attachments section (upload gated on
            // attachments.upload, delete on attachments.delete).
            'attachments' => $transfer->attachments()->with('uploader:id,name')->orderByDesc('id')->get(['id', 'original_name', 'size', 'created_at', 'uploaded_by'])->all(),
            'canUpload' => Gate::allows('upload', [Attachment::class, $business]),
            'canDelete' => Gate::allows('deleteAny', [Attachment::class, $business]),
        ]);
    }

    /**
     * Attach a file to an internal transfer (F12.4): the
     * transfer receipt or the bank confirmation. Transfers
     * have no `update` gate, so the upload permission is
     * the control; the transfer itself must be viewable.
     */
    public function attach(AttachmentUploadRequest $request, int $business, int $transfer): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('view', $transfer);
        Gate::authorize('upload', [Attachment::class, $business]);

        app(AttachmentService::class)->store($business, $transfer, $request->file('file'), $request->user());

        return redirect()->route('businesses.internal-transfers.show', [$business, $transfer]);
    }

    public function destroyAttachment(int $business, int $transfer, int $attachment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('view', $transfer);

        $row = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', InternalTransfer::class)
            ->where('attachable_id', $transfer->getKey())
            ->findOrFail($attachment);

        Gate::authorize('delete', $row);

        app(AttachmentService::class)->delete($row, request()->user());

        return redirect()->route('businesses.internal-transfers.show', [$business, $transfer]);
    }

    public function approve(int $business, int $transfer): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('approve', $transfer);

        $transfer = app(ApproveInternalTransferAction::class)($business, $transfer, request()->user());

        AuditLogger::record('internal_transfers.approved', $transfer, [
            'transfer_number' => $transfer->transfer_number,
        ]);

        return redirect()->route('businesses.internal-transfers.show', [
            'business' => $business->getKey(),
            'transfer' => $transfer->getKey(),
        ]);
    }

    public function dispatch(int $business, int $transfer): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('dispatch', $transfer);

        $transfer = app(DispatchInternalTransferAction::class)($business, $transfer, request()->user());

        AuditLogger::record('internal_transfers.dispatched', $transfer, [
            'transfer_number' => $transfer->transfer_number,
        ]);

        return redirect()->route('businesses.internal-transfers.show', [
            'business' => $business->getKey(),
            'transfer' => $transfer->getKey(),
        ]);
    }

    public function confirmReceipt(int $business, int $transfer): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('confirmReceipt', $transfer);

        $transfer = app(ConfirmInternalTransferReceiptAction::class)($business, $transfer, request()->user());

        AuditLogger::record('internal_transfers.received', $transfer, [
            'transfer_number' => $transfer->transfer_number,
        ]);

        return redirect()->route('businesses.internal-transfers.show', [
            'business' => $business->getKey(),
            'transfer' => $transfer->getKey(),
        ]);
    }

    public function reverse(int $business, int $transfer): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $transfer = $this->transferFor($business->getKey(), $transfer);

        Gate::authorize('reverse', $transfer);

        $reversal = app(ReverseInternalTransferAction::class)($business, $transfer, request()->user());

        AuditLogger::record('internal_transfers.reversed', $transfer, [
            'transfer_number' => $transfer->transfer_number,
            'reversal_number' => $reversal->transfer_number,
        ]);

        return redirect()->route('businesses.internal-transfers.show', [
            'business' => $business->getKey(),
            'transfer' => $reversal->getKey(),
        ]);
    }

    private function transferFor(int $businessId, int $transferId): InternalTransfer
    {
        return InternalTransfer::query()
            ->where('business_id', $businessId)
            ->where('id', $transferId)
            ->with(['fromAccount', 'toAccount'])
            ->firstOrFail();
    }
}
