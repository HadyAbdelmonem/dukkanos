<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One Google Drive connection per business (F12.12). The tokens are
// stored ENCRYPTED (Laravel's `encrypted` cast, APP_KEY) and are
// never rendered to the browser or written to a log. The folder is
// the business's own `DukkanOS Backups/<Business Name>/` folder.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->string('drive_folder_id')->nullable();
            $table->string('drive_folder_name')->nullable();
            $table->string('status')->default('disconnected');
            $table->dateTime('last_health_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_connections');
    }
};
