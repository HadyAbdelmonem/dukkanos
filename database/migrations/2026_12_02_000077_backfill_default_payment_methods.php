<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills the F5.5 default payment methods
// for businesses created before this
// migration. Self-contained: the method
// definitions are hardcoded here, mirroring
// SeedDefaultPaymentMethodsAction at the
// time of writing.
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $defaults = [
            ['code' => 'cash', 'name_ar' => 'نقدي', 'name_en' => 'Cash', 'icon' => 'cash', 'color' => '#10B981', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment', 'refund', 'transfer']), 'requires_reference' => false, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'instapay', 'name_ar' => 'إنستا باي', 'name_en' => 'InstaPay', 'icon' => 'instapay', 'color' => '#00B8D9', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment', 'refund', 'transfer']), 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => true],
            ['code' => 'vodafone_cash', 'name_ar' => 'فودافون كاش', 'name_en' => 'Vodafone Cash', 'icon' => 'wallet', 'color' => '#E60000', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment', 'refund', 'transfer']), 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => true],
            ['code' => 'wallet', 'name_ar' => 'محفظة إلكترونية', 'name_en' => 'E-Wallet', 'icon' => 'wallet', 'color' => '#7C3AED', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment', 'refund']), 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => true],
            ['code' => 'bank_transfer', 'name_ar' => 'تحويل بنكي', 'name_en' => 'Bank Transfer', 'icon' => 'bank', 'color' => '#101820', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment', 'refund', 'transfer']), 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'card', 'name_ar' => 'بطاقة', 'name_en' => 'Card', 'icon' => 'card', 'color' => '#475569', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment', 'refund']), 'requires_reference' => false, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'cheque', 'name_ar' => 'شيك', 'name_en' => 'Cheque', 'icon' => 'cheque', 'color' => '#92400E', 'allowed_transaction_types' => json_encode(['sale', 'receipt', 'payment']), 'requires_reference' => true, 'requires_attachment' => true, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'customer_credit', 'name_ar' => 'رصيد عميل', 'name_en' => 'Customer Credit', 'icon' => 'credit', 'color' => '#007A94', 'allowed_transaction_types' => json_encode(['sale', 'receipt']), 'requires_reference' => false, 'requires_attachment' => false, 'split_eligible' => false, 'is_manual_entry' => false],
        ];

        $businesses = DB::table('businesses')->select('id')->get();

        foreach ($businesses as $business) {
            foreach ($defaults as $method) {
                DB::table('payment_methods')->updateOrInsert(
                    ['business_id' => $business->id, 'code' => $method['code']],
                    [...$method, 'business_id' => $business->id, 'is_active' => true, 'default_account_id' => null, 'branch_ids' => null, 'created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        DB::table('payment_methods')->whereIn('code', ['cash', 'instapay', 'vodafone_cash', 'wallet', 'bank_transfer', 'card', 'cheque', 'customer_credit'])->delete();
    }
};
