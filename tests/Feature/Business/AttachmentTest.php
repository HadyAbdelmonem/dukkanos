<?php

use App\Models\AuditLog;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

/** @return array{User, Business} */
function attachmentBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$owner, $business];
}

function validPdf(string $name = 'registration.pdf'): UploadedFile
{
    $path = sys_get_temp_dir().'/'.uniqid('pdf_', true).'.pdf';
    file_put_contents($path, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");

    return new UploadedFile($path, $name, 'application/pdf', null, true);
}

function validImage(string $name = 'photo.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name);
}

function oversizedImage(): UploadedFile
{
    // The fake image is backed by a tmpfile() resource: when the
    // original object dies, the file is deleted. So the bytes are
    // copied to a real temp file first, then padded — appending
    // trailing bytes keeps the JPEG valid (decoders stop at the
    // EOI marker) while pushing the size past the 5 MB per-kind
    // limit.
    $image = UploadedFile::fake()->image('big.jpg');
    $bytes = file_get_contents($image->getPathname());
    $path = sys_get_temp_dir().'/'.uniqid('img_', true).'.jpg';
    file_put_contents($path, $bytes);
    file_put_contents($path, str_repeat('x', 6 * 1024 * 1024), FILE_APPEND);

    return new UploadedFile($path, 'big.jpg', 'image/jpeg', null, true);
}

function truncatedImage(): UploadedFile
{
    $image = UploadedFile::fake()->image('broken.jpg');
    $bytes = file_get_contents($image->getPathname());
    $path = sys_get_temp_dir().'/'.uniqid('img_', true).'.jpg';
    // The JPEG magic bytes survive, so finfo still says
    // image/jpeg — but the header is truncated, so getimagesize
    // fails. This is the malformed-file case the mimes rule
    // alone cannot catch.
    file_put_contents($path, substr($bytes, 0, 100));

    return new UploadedFile($path, 'broken.jpg', 'image/jpeg', null, true);
}

it('uploads a valid PDF and stores it privately', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => validPdf()])
        ->assertRedirect("/businesses/{$business->getKey()}/attachments");

    $row = Attachment::query()->firstOrFail();
    expect($row->business_id)->toBe($business->getKey())
        ->and($row->attachable_type)->toBe(Business::class)
        ->and($row->attachable_id)->toBe($business->getKey())
        ->and($row->original_name)->toBe('registration.pdf')
        ->and($row->mime_type)->toBe('application/pdf')
        ->and($row->disk)->toBe('local')
        ->and($row->path)->toStartWith("attachments/{$business->getKey()}/")
        ->and(Storage::disk('local')->exists($row->path))->toBeTrue()
        ->and(Storage::disk('local')->exists('registration.pdf'))->toBeFalse();
});

it('uploads a valid image', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => validImage()])
        ->assertRedirect();

    expect(Attachment::query()->count())->toBe(1);
});

it('rejects a disallowed file type', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", [
        'file' => UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload'),
    ])->assertSessionHasErrors('file');

    expect(Attachment::query()->count())->toBe(0);
});

it('rejects an image over the 5 MB per-kind limit', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => oversizedImage()])
        ->assertSessionHasErrors('file');

    expect(Attachment::query()->count())->toBe(0);
});

it('rejects a malformed image that passes the MIME check', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => truncatedImage()])
        ->assertSessionHasErrors('file');

    expect(Attachment::query()->count())->toBe(0);
});

it('rejects a PDF without a PDF header', function () {
    [, $business] = attachmentBusiness();

    $path = sys_get_temp_dir().'/'.uniqid('txt_', true).'.pdf';
    file_put_contents($path, 'hello, this is not a pdf at all');
    $file = new UploadedFile($path, 'fake.pdf', 'application/pdf', null, true);

    post("/businesses/{$business->getKey()}/attachments", ['file' => $file])
        ->assertSessionHasErrors('file');

    expect(Attachment::query()->count())->toBe(0);
});

it('downloads through a signed URL and audits the upload', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => validPdf()])->assertRedirect();

    $row = Attachment::query()->firstOrFail();

    $url = app(AttachmentService::class)->downloadUrl($row);
    $response = get($url);

    $response->assertOk();
    $response->assertHeader('content-disposition', 'attachment; filename=registration.pdf');
    expect($response->streamedContent())->toContain('%PDF-1.4');

    expect(AuditLog::query()->where('action', 'attachments.uploaded')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'attachments.uploaded')->first()->business_id)->toBe($business->getKey());
});

it('rejects an expired signed URL', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => validPdf()])->assertRedirect();
    $row = Attachment::query()->firstOrFail();

    $url = URL::temporarySignedRoute(
        'businesses.attachments.download',
        now()->subMinute(),
        ['business' => $business->getKey(), 'attachment' => $row->getKey()],
    );

    get($url)->assertForbidden();
});

it('rejects a tampered signed URL', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => validPdf()])->assertRedirect();
    $row = Attachment::query()->firstOrFail();

    $url = app(AttachmentService::class)->downloadUrl($row);
    $tampered = str_replace("/attachments/{$row->getKey()}/", '/attachments/'.($row->getKey() + 1).'/', $url);

    get($tampered)->assertForbidden();
});

it('blocks a cross-tenant download', function () {
    [, $a] = attachmentBusiness();
    $b = createBusinessFor(createUser());
    $otherMember = createUser();
    addMemberWithRole($otherMember, $b, RoleTemplates::TEMPLATE_CASHIER);

    post("/businesses/{$a->getKey()}/attachments", ['file' => validPdf()])->assertRedirect();
    $row = Attachment::query()->firstOrFail();
    $url = app(AttachmentService::class)->downloadUrl($row);

    // The signature is valid — but the actor is a member of B,
    // not A, so the tenant layer 404s before the file is served.
    // (A plain member, not an owner: owners without 2FA would be
    // redirected to enrollment before the tenant layer runs.)
    actingAs($otherMember);
    get($url)->assertNotFound();
});

it('blocks a download without the view permission', function () {
    // actingAsOwner: a plain createUser() owner without 2FA would
    // be redirected to enrollment and the upload would never happen.
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);

    post("/businesses/{$business->getKey()}/attachments", ['file' => validPdf()])->assertRedirect();
    $row = Attachment::query()->firstOrFail();
    $url = app(AttachmentService::class)->downloadUrl($row);

    actingAs($cashier);
    get($url)->assertForbidden();
});

it('soft-deletes and audits the deletion', function () {
    [, $business] = attachmentBusiness();

    post("/businesses/{$business->getKey()}/attachments", ['file' => validPdf()])->assertRedirect();
    $row = Attachment::query()->firstOrFail();
    $url = app(AttachmentService::class)->downloadUrl($row);

    delete("/businesses/{$business->getKey()}/attachments/{$row->getKey()}")
        ->assertRedirect("/businesses/{$business->getKey()}/attachments");

    expect(Attachment::query()->count())->toBe(0)
        ->and(Attachment::withTrashed()->count())->toBe(1)
        ->and(Attachment::withTrashed()->first()->trashed())->toBeTrue()
        ->and(Storage::disk('local')->exists($row->path))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'attachments.deleted')->count())->toBe(1);

    // A soft-deleted attachment no longer downloads.
    get($url)->assertNotFound();
});

it('lists only this business attachments', function () {
    [, $a] = attachmentBusiness();
    $b = createBusiness();

    post("/businesses/{$a->getKey()}/attachments", ['file' => validPdf('a.pdf')])->assertRedirect();

    Attachment::create([
        'business_id' => $b->getKey(),
        'attachable_type' => Business::class,
        'attachable_id' => $b->getKey(),
        'original_name' => 'b.pdf',
        'mime_type' => 'application/pdf',
        'size' => 100,
        'disk' => 'local',
        'path' => 'attachments/999/x.pdf',
    ]);

    get("/businesses/{$a->getKey()}/attachments")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Attachments/Index')
            ->where('attachments.total', 1)
            ->where('attachments.data.0.original_name', 'a.pdf'));
});
