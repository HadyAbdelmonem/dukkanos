<?php

use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Permission;
use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

it('grants the attachment permissions to the right templates', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);

    $expected = [
        RoleTemplates::TEMPLATE_OWNER => ['attachments.view', 'attachments.upload', 'attachments.delete'],
        RoleTemplates::TEMPLATE_MANAGER => ['attachments.view', 'attachments.upload', 'attachments.delete'],
        RoleTemplates::TEMPLATE_ACCOUNTANT => ['attachments.view'],
        RoleTemplates::TEMPLATE_CASHIER => [],
        RoleTemplates::TEMPLATE_WAREHOUSE => [],
    ];

    foreach ($expected as $template => $permissions) {
        $role = $business->roles()->where('template', $template)->firstOrFail();

        foreach (['attachments.view', 'attachments.upload', 'attachments.delete'] as $permission) {
            expect($role->permissions()->where('name', $permission)->exists())
                ->toBe(in_array($permission, $permissions, true), "$template / $permission");
        }
    }
});

it('backfills the attachment permissions via migration 000017', function () {
    // Same proof as the audit migration: remove the grants from
    // a template role, re-run up(), and they come back.
    $owner = createUser();
    $business = createBusinessFor($owner);
    $managerRole = $business->roles()->where('template', RoleTemplates::TEMPLATE_MANAGER)->firstOrFail();
    $permissionIds = Permission::query()
        ->whereIn('name', ['attachments.view', 'attachments.upload'])
        ->pluck('id');
    $managerRole->permissions()->detach($permissionIds);

    expect($managerRole->permissions()->where('name', 'attachments.view')->exists())->toBeFalse();

    // up() creates the table too, so drop it first — the
    // re-run then proves both the table creation and the grant
    // backfill against the already-existing template roles.
    Schema::dropIfExists('attachments');

    $migration = require database_path('migrations/2026_12_01_000017_create_attachments_table.php');
    $migration->up();

    expect($managerRole->fresh()->permissions()->where('name', 'attachments.view')->exists())->toBeTrue()
        ->and($managerRole->fresh()->permissions()->where('name', 'attachments.upload')->exists())->toBeTrue();
});

it('lets the manager upload and delete (manager has every permission)', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);
    $manager = createUser();
    addMemberWithRole($manager, $business, RoleTemplates::TEMPLATE_MANAGER);
    actingAs($manager);

    $path = sys_get_temp_dir().'/'.uniqid('pdf_', true).'.pdf';
    file_put_contents($path, "%PDF-1.4\n%%EOF\n");
    $file = new UploadedFile($path, 'doc.pdf', 'application/pdf', null, true);

    post("/businesses/{$business->getKey()}/attachments", ['file' => $file])->assertRedirect();

    $row = Attachment::query()->firstOrFail();

    delete("/businesses/{$business->getKey()}/attachments/{$row->getKey()}")->assertRedirect();
    expect($row->fresh()->trashed())->toBeTrue();
});

it('lets the accountant view but not upload', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);
    $accountant = createUser();
    addMemberWithRole($accountant, $business, RoleTemplates::TEMPLATE_ACCOUNTANT);
    actingAs($accountant);

    get("/businesses/{$business->getKey()}/attachments")->assertOk();

    $path = sys_get_temp_dir().'/'.uniqid('pdf_', true).'.pdf';
    file_put_contents($path, "%PDF-1.4\n%%EOF\n");
    $file = new UploadedFile($path, 'doc.pdf', 'application/pdf', null, true);

    post("/businesses/{$business->getKey()}/attachments", ['file' => $file])->assertForbidden();
});

it('denies the cashier entirely', function () {
    $owner = createUser();
    $business = createBusinessFor($owner);
    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    get("/businesses/{$business->getKey()}/attachments")->assertForbidden();
});
