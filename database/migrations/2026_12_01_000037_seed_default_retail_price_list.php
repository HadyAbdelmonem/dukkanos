<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Seeds the default Retail price list (see
// docs/phase3/03-f3.3-plan.md §0.8) for every business created
// before F3.3. New businesses get it from CreateBusinessAction.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $businesses = DB::table('businesses')->select('id')->get();

        foreach ($businesses as $business) {
            DB::table('price_lists')->updateOrInsert(
                ['business_id' => $business->id, 'name' => 'Retail'],
                ['status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        // Intentional no-op: the seeded lists are ordinary lists
        // afterwards and may already hold prices.
    }
};
