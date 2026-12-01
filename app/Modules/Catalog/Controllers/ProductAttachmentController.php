<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Catalog\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Product images (F3.1). Reuses the F2.7 `AttachmentService` —
 * the attachable is the product, the file rules and the signed
 * download route are the same as business documents. Upload and
 * delete are gated by the existing `attachments.upload` /
 * `attachments.delete` permissions (one seam for file handling).
 */
final class ProductAttachmentController extends Controller
{
    use ResolvesBusiness;

    public function __construct(private readonly AttachmentService $attachments) {}

    public function store(
        int $business,
        int $product,
        AttachmentUploadRequest $request,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('upload', [Attachment::class, $business]);

        $this->attachments->store($business, $product, $request->file('file'), $request->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('attachments.uploaded'));
    }

    public function destroy(int $business, int $product, int $attachment): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        $row = Attachment::query()
            ->where('business_id', $business->getKey())
            ->where('attachable_type', Product::class)
            ->where('attachable_id', $product->getKey())
            ->findOrFail($attachment);

        Gate::authorize('delete', $row);

        $this->attachments->delete($row, $this->user());

        return redirect()->route('businesses.products.show', [$business, $product])
            ->with('success', trans('attachments.deleted'));
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}
