<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.2: projects + their BOQ lines. A project is a client job
// (site, dates, status); the BOQ is the priced item list the
// quotation is built from. The delivered quantity is COMPUTED
// from the posted invoices (D4), never stored.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('site_address')->nullable();
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'code'], 'prj_business_code_unique');
            $table->index(['business_id', 'status'], 'prj_business_status_idx');
            $table->index(['business_id', 'customer_id'], 'prj_business_customer_idx');
        });

        Schema::create('project_boq_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_price', 18, 4);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['project_id', 'sort_order'], 'pbl_project_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_boq_lines');
        Schema::dropIfExists('projects');
    }
};
