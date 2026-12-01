<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Business documents (F2.7, E2.9). The attachable here is the
 * business itself; the service is polymorphic, so later features
 * (products, invoices, expenses) reuse it without new upload code.
 * Downloads go through a signed route (`signed` middleware, 30-min
 * TTL) and are authorised + streamed here — files are never served
 * by a direct URL.
 */
final class AttachmentController
{
    use ResolvesBusiness;

    public function __construct(private readonly AttachmentService $attachments) {}

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Attachment::class, $business]);

        $tz = $business->timezone;

        $rows = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', Business::class)
            ->where('attachable_id', $business->getKey())
            ->with('uploader:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $rows->getCollection()->transform(fn (Attachment $row) => [
            'id' => $row->getKey(),
            'original_name' => $row->original_name,
            'mime_type' => $row->mime_type,
            'size' => $row->size,
            'uploaded_by' => $row->uploader !== null ? $row->uploader->name : null,
            'created_at' => $row->created_at->setTimezone($tz)->format('Y-m-d H:i'),
            'download_url' => $this->attachments->downloadUrl($row),
        ]);

        return Inertia::render('Business/Attachments/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'attachments' => $rows,
        ]);
    }

    public function store(int $business, AttachmentUploadRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('upload', [Attachment::class, $business]);

        $this->attachments->store($business, $business, $request->file('file'), $request->user());

        return redirect()
            ->route('businesses.attachments.index', $business)
            ->with('success', __('attachments.uploaded'));
    }

    public function destroy(int $business, int $attachment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $row = Attachment::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($attachment);

        Gate::authorize('delete', $row);

        $this->attachments->delete($row, $this->user());

        return redirect()
            ->route('businesses.attachments.index', $business)
            ->with('success', __('attachments.deleted'));
    }

    /**
     * The route carries the `signed` middleware: an expired or
     * tampered URL is rejected (403) before this runs. The
     * controller still authorises the tenant + permission, so a
     * valid signature for another business's file cannot be
     * reused here.
     */
    public function download(int $business, int $attachment): StreamedResponse
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Attachment::class, $business]);

        $row = Attachment::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($attachment);

        return Storage::disk($row->disk)->download($row->path, $row->original_name);
    }
}
