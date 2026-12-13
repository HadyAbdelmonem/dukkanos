<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

// Settings/rest Batch C (final): root redirect, attachments
// search/filters, audit CSV export, backups props, 500 reference.

it('redirects guests from the root to login and auth users to businesses', function () {
    get('/')->assertRedirect('/login');

    actingAsOwner();

    get('/')->assertRedirect('/businesses');
});

it('searches attachments by filename and filters by uploader and date', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createUser();

    $invoice = Attachment::factory()->create([
        'business_id' => $business->getKey(),
        'attachable_id' => $business->getKey(),
        'uploaded_by' => $owner->getKey(),
        'original_name' => 'supplier-invoice.pdf',
    ]);
    Attachment::factory()->create([
        'business_id' => $business->getKey(),
        'attachable_id' => $business->getKey(),
        'uploaded_by' => $other->getKey(),
        'original_name' => 'warehouse-photo.jpg',
    ]);
    $invoice->created_at = now()->subDays(10);
    $invoice->save();

    $base = "/businesses/{$business->getKey()}/attachments";

    get("{$base}?q=invoice")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Attachments/Index')
            ->where('attachments.total', 1)
            ->where('attachments.data.0.original_name', 'supplier-invoice.pdf')
            ->where('filters.q', 'invoice'));

    get("{$base}?uploader_id={$other->getKey()}")
        ->assertInertia(fn ($page) => $page
            ->where('attachments.total', 1)
            ->where('attachments.data.0.original_name', 'warehouse-photo.jpg'));

    $from = now()->subDays(2)->toDateString();
    get("{$base}?date_from={$from}")
        ->assertInertia(fn ($page) => $page
            ->where('attachments.total', 1)
            ->where('attachments.data.0.original_name', 'warehouse-photo.jpg'));

    // Uploader options list both uploaders of this business.
    get($base)->assertInertia(fn ($page) => $page->has('uploaders', 2));
});

it('rejects an inverted attachment date range with inline errors', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    getJson("/businesses/{$business->getKey()}/attachments?date_from=2026-12-02&date_to=2026-12-01")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('date_to');
});

it('exports the filtered audit log as CSV for audit.view holders only', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    AuditLog::create([
        'business_id' => $business->getKey(),
        'user_id' => $owner->getKey(),
        'action' => 'business.updated',
        'changes' => ['name' => ['old' => 'Old', 'new' => 'New']],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Test Agent',
    ]);
    AuditLog::create([
        'business_id' => $business->getKey(),
        'user_id' => null,
        'action' => 'branch.created',
        'changes' => [],
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Test Agent',
    ]);

    $response = get("/businesses/{$business->getKey()}/audit/export?action=business.updated")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();
    expect($csv)->toContain('business.updated')
        ->and($csv)->toContain($owner->email)
        ->and($csv)->not->toContain('branch.created')
        // The before/after payload is never bulk-exported.
        ->and($csv)->not->toContain('Old')
        // Displayed datetimes are dd/mm/yyyy + time, never ISO.
        ->and(preg_match('/\b\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}\b/', $csv))->toBe(1)
        ->and(preg_match('/\b\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $csv))->toBe(0);

    // A cashier (no audit.view) is refused, same as viewing.
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/audit/export")->assertForbidden();
});

it('exposes backup point statuses and retention for the Arabic badges', function () {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    BackupPoint::create([
        'business_id' => $business->getKey(),
        'intended_at' => now(),
        'status' => BackupPoint::STATUS_SUCCEEDED,
        'retention_class' => BackupPoint::RETENTION_HOURLY,
    ]);

    get("/businesses/{$business->getKey()}/backups")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Backups/Index')
            ->where('points.0.status', 'succeeded')
            ->has('retention.hourly')
            ->has('retention.daily')
            ->has('retention.monthly')
            ->has('restores', 0));

    // Every status the badge can render has an ar+en label.
    foreach (['pending', 'running', 'succeeded', 'failed', 'missed', 'verifying', 'restoring', 'rolled_back'] as $status) {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            expect(__("backups.status_{$status}"))->not->toBe("backups.status_{$status}");
        }
    }
});

it('shows the request reference id on the 500 page without internals', function () {
    Route::middleware('web')->get('/batch-c-boom', function () {
        throw new RuntimeException('secret internal detail');
    });

    $response = get('/batch-c-boom')->assertStatus(500);

    $response->assertInertia(fn ($page) => $page
        ->component('Errors/500')
        ->where('status', 500)
        ->where('requestId', fn ($id) => is_string($id) && $id !== ''));

    expect($response->getContent())->not->toContain('secret internal detail');
});
