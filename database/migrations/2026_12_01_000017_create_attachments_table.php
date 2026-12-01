<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Polymorphic attachments (F2.7, E2.9). Files live on the
     * private `local` disk under `attachments/{business_id}/`
     * with a random name; the original filename is display-only.
     * Deletes are soft-deletes: the row is kept (and the file
     * with it) so a deletion is reversible until retention
     * purges it (Phase 12).
     *
     * Also backfills the three attachment permissions
     * (attachments.view/upload/delete) into the catalog and
     * grants them to the template roles, like migration 000016
     * did for audit.view.
     */
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('attachable_type');
            $table->unsignedBigInteger('attachable_id');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->string('disk')->default('local');
            $table->string('path');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'attachable_type', 'attachable_id'], 'attachments_tenant_attachable_index');
        });

        $now = now();

        $grants = [
            'attachments.view' => ['owner', 'manager', 'accountant'],
            'attachments.upload' => ['owner', 'manager'],
            'attachments.delete' => ['owner'],
        ];

        foreach ($grants as $name => $templates) {
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $name,
                    'scope' => 'tenant',
                    'description' => match ($name) {
                        'attachments.view' => 'View and download business attachments.',
                        'attachments.upload' => 'Upload business attachments.',
                        'attachments.delete' => 'Delete business attachments.',
                    },
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $roleIds = DB::table('roles')->whereIn('template', $templates)->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');

        $permissionIds = DB::table('permissions')
            ->whereIn('name', ['attachments.view', 'attachments.upload', 'attachments.delete'])
            ->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
