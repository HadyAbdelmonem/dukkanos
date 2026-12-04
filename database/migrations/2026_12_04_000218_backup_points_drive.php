<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The Drive copy of a backup point (F12.12): the Drive file id and
// when the copy landed. A point with a null drive_file_id was never
// copied (gate closed, no connection, or the copy failed) — the
// local file is always the restore source.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_points', function (Blueprint $table): void {
            $table->string('drive_file_id')->nullable()->after('checksum');
            $table->dateTime('drive_copied_at')->nullable()->after('drive_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('backup_points', function (Blueprint $table): void {
            $table->dropColumn(['drive_file_id', 'drive_copied_at']);
        });
    }
};
