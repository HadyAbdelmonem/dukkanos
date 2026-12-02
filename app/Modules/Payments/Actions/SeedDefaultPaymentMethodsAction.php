<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Payments\Models\PaymentMethod;

/**
 * Seeds the 8 default payment methods for
 * a business (F5.5). Idempotent by code —
 * calling it twice creates 8 rows, not 16.
 * The wallet methods are manual-entry
 * (E5.2): recording them is staff entry,
 * never a provider check.
 */
final class SeedDefaultPaymentMethodsAction extends Action
{
    /** @return array<int, array<string, mixed>> */
    public static function defaults(): array
    {
        return [
            ['code' => 'cash', 'name_ar' => 'نقدي', 'name_en' => 'Cash', 'icon' => 'cash', 'color' => '#10B981', 'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund', 'transfer'], 'requires_reference' => false, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'instapay', 'name_ar' => 'إنستا باي', 'name_en' => 'InstaPay', 'icon' => 'instapay', 'color' => '#00B8D9', 'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund', 'transfer'], 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => true],
            ['code' => 'vodafone_cash', 'name_ar' => 'فودافون كاش', 'name_en' => 'Vodafone Cash', 'icon' => 'wallet', 'color' => '#E60000', 'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund', 'transfer'], 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => true],
            ['code' => 'wallet', 'name_ar' => 'محفظة إلكترونية', 'name_en' => 'E-Wallet', 'icon' => 'wallet', 'color' => '#7C3AED', 'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund'], 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => true],
            ['code' => 'bank_transfer', 'name_ar' => 'تحويل بنكي', 'name_en' => 'Bank Transfer', 'icon' => 'bank', 'color' => '#101820', 'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund', 'transfer'], 'requires_reference' => true, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'card', 'name_ar' => 'بطاقة', 'name_en' => 'Card', 'icon' => 'card', 'color' => '#475569', 'allowed_transaction_types' => ['sale', 'receipt', 'payment', 'refund'], 'requires_reference' => false, 'requires_attachment' => false, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'cheque', 'name_ar' => 'شيك', 'name_en' => 'Cheque', 'icon' => 'cheque', 'color' => '#92400E', 'allowed_transaction_types' => ['sale', 'receipt', 'payment'], 'requires_reference' => true, 'requires_attachment' => true, 'split_eligible' => true, 'is_manual_entry' => false],
            ['code' => 'customer_credit', 'name_ar' => 'رصيد عميل', 'name_en' => 'Customer Credit', 'icon' => 'credit', 'color' => '#007A94', 'allowed_transaction_types' => ['sale', 'receipt'], 'requires_reference' => false, 'requires_attachment' => false, 'split_eligible' => false, 'is_manual_entry' => false],
        ];
    }

    protected function handle(mixed ...$args): int
    {
        /** @var Business $business */
        [$business] = $args;

        $created = 0;

        foreach (self::defaults() as $method) {
            $row = PaymentMethod::firstOrCreate(
                ['business_id' => $business->getKey(), 'code' => $method['code']],
                [...$method, 'business_id' => $business->getKey(), 'is_active' => true],
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }
}
