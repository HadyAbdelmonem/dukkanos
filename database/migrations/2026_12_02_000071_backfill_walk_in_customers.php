<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F5.3 walk-in customer for
// businesses created before this migration.
// Self-contained: the fixed code and name
// are hardcoded here, mirroring
// EnsureWalkInCustomerAction at the time of
// writing. Businesses created after this
// migration get theirs from
// CreateBusinessAction.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $businesses = DB::table('businesses')->select('id')->get();

        foreach ($businesses as $business) {
            $exists = DB::table('customers')
                ->where('business_id', $business->id)
                ->where('is_walk_in', true)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('customers')->insert([
                'business_id' => $business->id,
                'group_id' => null,
                'code' => 'WALK-IN',
                'name' => 'عميل نقدي',
                'phone' => null,
                'tax_id' => null,
                'credit_limit' => '0.0000',
                'payment_terms_days' => 0,
                'default_price_list_id' => null,
                'status' => 'active',
                'notes' => null,
                'opening_balance' => '0.0000',
                'tags' => null,
                'is_walk_in' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('customers')->where('is_walk_in', true)->where('code', 'WALK-IN')->delete();
    }
};
