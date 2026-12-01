<?php

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

function attachmentService(): AttachmentService
{
    return app(AttachmentService::class);
}

it('stores a file for a branch attachable (polymorphic)', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);

    $path = sys_get_temp_dir().'/'.uniqid('pdf_', true).'.pdf';
    file_put_contents($path, "%PDF-1.4\n%%EOF\n");
    $file = new UploadedFile($path, 'branch-doc.pdf', 'application/pdf', null, true);

    $row = attachmentService()->store($business, $branch, $file, $owner);

    expect($row->attachable_type)->toBe(Branch::class)
        ->and($row->attachable_id)->toBe($branch->getKey())
        ->and($row->business_id)->toBe($business->getKey())
        ->and(Storage::disk('local')->exists($row->path))->toBeTrue();
});

it('builds a signed download URL that validates', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $row = Attachment::factory()->create([
        'business_id' => $business->getKey(),
        'attachable_type' => Business::class,
        'attachable_id' => $business->getKey(),
    ]);

    $url = attachmentService()->downloadUrl($row);

    expect($url)->toContain("/businesses/{$business->getKey()}/attachments/{$row->getKey()}/download")
        ->and($url)->toContain('signature=')
        ->and(URL::hasValidSignature(Request::create($url)))->toBeTrue();
});

it('soft-deletes through the service', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    $row = Attachment::factory()->create([
        'business_id' => $business->getKey(),
        'attachable_type' => Business::class,
        'attachable_id' => $business->getKey(),
    ]);

    attachmentService()->delete($row, $owner);

    expect(Attachment::query()->count())->toBe(0)
        ->and(Attachment::withTrashed()->count())->toBe(1);
});

it('resolves kinds and limits from the MIME, not the extension', function () {
    expect(AttachmentService::kindForMime('image/jpeg'))->toBe('image')
        ->and(AttachmentService::kindForMime('application/pdf'))->toBe('pdf')
        ->and(AttachmentService::kindForMime('application/x-msdownload'))->toBeNull()
        ->and(AttachmentService::maxKbForMime('image/jpeg'))->toBe(5120)
        ->and(AttachmentService::maxKbForMime('application/pdf'))->toBe(10240);
});
