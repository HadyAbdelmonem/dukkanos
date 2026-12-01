<?php

use App\Modules\Business\Support\RoleTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissions (F2.4). A GLOBAL catalog (no business_id): the
     * same permission names exist for every business, and each
     * business's roles pick a subset. Seeded from RoleTemplates —
     * insert-if-missing, so re-running is safe. Later features add
     * their permissions to RoleTemplates and to this seed.
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('scope');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        $now = now();

        foreach (RoleTemplates::catalog() as $name => $definition) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                [
                    'scope' => $definition['scope'],
                    'description' => $definition['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
