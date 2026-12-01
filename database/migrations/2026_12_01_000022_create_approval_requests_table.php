<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Approval requests (F2.9, E2.7). The maker-checker record:
     * who asked, what is being approved (polymorphic approvable),
     * the amount, who decided, with what reason, and when. A
     * decided request is never edited — a new request is made
     * instead. The first real approvable (cash transfers) arrives
     * at F5.8; until then the service is proven by tests.
     */
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('approvable_type');
            $table->unsignedBigInteger('approvable_id');
            $table->string('action');
            $table->decimal('amount', 18, 4);
            $table->foreignId('maker_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('checker_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'approvable_type', 'approvable_id'], 'approval_requests_tenant_approvable_index');
            $table->index(['business_id', 'status'], 'approval_requests_tenant_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
