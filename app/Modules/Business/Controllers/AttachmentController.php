<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [Attachment::class, $business]);

        // Search by filename + uploader/date filters
        // (Settings/rest Batch C); invalid values 422 inline
        // rather than silently widening the list.
        $validated = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'uploader_id' => ['sometimes', 'nullable', 'integer'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $tz = $business->timezone;

        $query = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', Business::class)
            ->where('attachable_id', $business->getKey())
            ->with('uploader:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($validated['q'])) {
            $query->where('original_name', 'like', '%'.$validated['q'].'%');
        }

        if (! empty($validated['uploader_id'])) {
            $query->where('uploaded_by', $validated['uploader_id']);
        }

        if (! empty($validated['date_from'])) {
            $query->where('created_at', '>=', Carbon::parse($validated['date_from'], $tz)->startOfDay()->utc());
        }

        if (! empty($validated['date_to'])) {
            $query->where('created_at', '<=', Carbon::parse($validated['date_to'], $tz)->endOfDay()->utc());
        }

        $rows = $query->paginate(15)->withQueryString();

        $rows->getCollection()->transform(fn (Attachment $row) => [
            'id' => $row->getKey(),
            'original_name' => $row->original_name,
            'mime_type' => $row->mime_type,
            'size' => $row->size,
            'uploaded_by' => $row->uploader !== null ? $row->uploader->name : null,
            'created_at' => $row->created_at->setTimezone($tz)->format('Y-m-d H:i'),
            'download_url' => $this->attachments->downloadUrl($row),
        ]);

        // Uploader filter options: only users who actually
        // uploaded a document to THIS business.
        $uploaderIds = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', Business::class)
            ->where('attachable_id', $business->getKey())
            ->whereNotNull('uploaded_by')
            ->distinct()
            ->pluck('uploaded_by');

        return Inertia::render('Business/Attachments/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'attachments' => $rows,
            'filters' => [
                'q' => $validated['q'] ?? null,
                'uploader_id' => isset($validated['uploader_id']) ? (int) $validated['uploader_id'] : null,
                'date_from' => $validated['date_from'] ?? null,
                'date_to' => $validated['date_to'] ?? null,
            ],
            'uploaders' => User::query()
                ->whereIn('id', $uploaderIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user) => ['id' => $user->getKey(), 'name' => $user->name])
                ->all(),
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
