<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Seed the first cash account from the first-run wizard
     * (F2.8 → F2.9). Closes the F2.8 contract: the wizard recorded
     * `business_settings.first_cashbox_name`, and F2.9 materialises
     * it as a real cash account. F5.4 must NOT re-seed.
     *
     * Idempotent: a business that already has a cash account is
     * skipped, and a business with no name recorded (created via
     * the normal create page, or before the wizard existed) gets
     * nothing. Re-running is safe.
     */
    public function up(): void
    {
        $now = now();

        $businesses = DB::table('businesses')
            ->join('business_settings', 'business_settings.business_id', '=', 'businesses.id')
            ->whereNotNull('business_settings.first_cashbox_name')
            ->where('business_settings.first_cashbox_name', '<>', '')
            ->select('businesses.id', 'businesses.base_currency', 'business_settings.first_cashbox_name')
            ->get();

        foreach ($businesses as $business) {
            $exists = DB::table('cash_accounts')
                ->where('business_id', $business->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $branchId = DB::table('branches')
                ->where('business_id', $business->id)
                ->orderBy('id')
                ->value('id');

            DB::table('cash_accounts')->insert([
                'business_id' => $business->id,
                'branch_id' => $branchId,
                'name_ar' => $business->first_cashbox_name,
                'name_en' => $business->first_cashbox_name,
                'type' => 'cashbox',
                'currency' => $business->base_currency ?? 'EGP',
                'status' => 'active',
                'masked_identifier' => null,
                'opening_balance' => 0,
                'opening_date' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Seeded accounts are real records now; rolling back the
        // migration does not delete them. F5.4 owns account
        // lifecycle from here on.
    }
};
