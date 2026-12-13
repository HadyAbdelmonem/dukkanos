<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\ChartOfAccount;

/**
 * The fixed registry of system roles (F4.2).
 * Each role declares the account types it may
 * map to and the default template code it seeds
 * to. The posting engine (F4.4) and the matrix
 * (F4.8) resolve accounts by these keys — never
 * by hardcoded account IDs.
 */
final class SystemAccountRole
{
    public const GROUP_CONTROL = 'control';

    public const GROUP_CASH_ACCOUNT = 'cash_account';

    /**
     * @return list<array{key: string, group: string, name_ar: string, name_en: string, allowed_types: list<string>, default_code: string|null}>
     */
    public static function roles(): array
    {
        $a = ChartOfAccount::TYPE_ASSET;
        $l = ChartOfAccount::TYPE_LIABILITY;
        $e = ChartOfAccount::TYPE_EQUITY;
        $r = ChartOfAccount::TYPE_REVENUE;
        $x = ChartOfAccount::TYPE_EXPENSE;

        return [
            // Control accounts.
            self::role('cash', self::GROUP_CONTROL, 'الصندوق', 'Cash', [$a], '1110'),
            self::role('bank', self::GROUP_CONTROL, 'البنك', 'Bank', [$a], '1120'),
            self::role('e_wallet', self::GROUP_CONTROL, 'المحافظ الإلكترونية', 'E-wallets', [$a], '1130'),
            self::role('receivables', self::GROUP_CONTROL, 'العملاء', 'Receivables', [$a], '1210'),
            self::role('payables', self::GROUP_CONTROL, 'الموردون', 'Payables', [$l], '2110'),
            self::role('expense_payables', self::GROUP_CONTROL, 'مصروفات مستحقة', 'Accrued expenses', [$l], '2120'),
            self::role('salaries_expense', self::GROUP_CONTROL, 'رواتب وأجور', 'Salaries & wages', [$x], '5230'),
            self::role('salaries_payable', self::GROUP_CONTROL, 'رواتب مستحقة', 'Salaries payable', [$l], '2130'),
            self::role('inventory', self::GROUP_CONTROL, 'المخزون', 'Inventory', [$a], '1310'),
            self::role('sales', self::GROUP_CONTROL, 'المبيعات', 'Sales', [$r], '4100'),
            self::role('sales_returns', self::GROUP_CONTROL, 'مردودات المبيعات', 'Sales returns', [$r], '4200'),
            self::role('discounts', self::GROUP_CONTROL, 'الخصومات الممنوحة', 'Discounts allowed', [$r], '4300'),
            self::role('cogs', self::GROUP_CONTROL, 'تكلفة البضاعة المباعة', 'Cost of goods sold', [$x], '5100'),
            self::role('expenses', self::GROUP_CONTROL, 'المصروفات التشغيلية', 'Operating expenses', [$x], '5200'),
            self::role('vat_input', self::GROUP_CONTROL, 'ضريبة مدخلات', 'VAT input', [$a], '1510'),
            self::role('vat_output', self::GROUP_CONTROL, 'ضريبة مخرجات', 'VAT output', [$l], '2410'),
            self::role('customer_advances', self::GROUP_CONTROL, 'دفعات مقدمة من العملاء', 'Customer advances', [$l], '2210'),
            self::role('supplier_advances', self::GROUP_CONTROL, 'دفعات مقدمة للموردين', 'Supplier advances', [$a], '1410'),
            self::role('cheques_under_collection', self::GROUP_CONTROL, 'شيكات تحت التحصيل', 'Cheques under collection', [$a], '1430'),
            self::role('in_transit', self::GROUP_CONTROL, 'تحويلات قيد التنفيذ', 'In-transit transfers', [$a], '1440'),
            self::role('cheques_payable', self::GROUP_CONTROL, 'شيكات مستحقة الدفع', 'Cheques payable', [$l], '2300'),
            self::role('fx_gain', self::GROUP_CONTROL, 'أرباح فروق عملة', 'FX gains', [$r], '4400'),
            self::role('other_income', self::GROUP_CONTROL, 'إيرادات أخرى', 'Other income', [$r], '4500'),
            self::role('fx_loss', self::GROUP_CONTROL, 'خسائر فروق عملة', 'FX losses', [$x], '5400'),
            self::role('cash_reconciliation', self::GROUP_CONTROL, 'فروق مطابقة نقدية', 'Cash reconciliation differences', [$x], '5410'),
            self::role('owner_capital', self::GROUP_CONTROL, 'رأس المال', 'Owner capital', [$e], '3100'),
            self::role('owner_drawings', self::GROUP_CONTROL, 'مسحوبات المالك', 'Owner drawings', [$e], '3200'),
            self::role('opening_balance_equity', self::GROUP_CONTROL, 'حساب التسوية الافتتاحية', 'Opening balance equity', [$e], '3300'),
            self::role('retained_earnings', self::GROUP_CONTROL, 'أرباح محتجزة', 'Retained earnings', [$e], '3400'),
            self::role('inventory_adjustment', self::GROUP_CONTROL, 'تسويات المخزون', 'Inventory adjustments', [$x], '5300'),
            self::role('accumulated_depreciation', self::GROUP_CONTROL, 'مجمع إهلاك الأصول الثابتة', 'Accumulated depreciation', [$a], '1690'),
            self::role('depreciation_expense', self::GROUP_CONTROL, 'إهلاك الأصول الثابتة', 'Depreciation expense', [$x], '5310'),
            self::role('disposal_loss', self::GROUP_CONTROL, 'خسائر التصرف في الأصول', 'Loss on disposal of assets', [$x], '5320'),
            self::role('landed_cost_clearing', self::GROUP_CONTROL, 'تسوية تكاليف الشحن', 'Landed cost clearing', [$a], '1550'),
            self::role('employee_receivables', self::GROUP_CONTROL, 'سلف موظفين', 'Employee advances', [$a], '1422'),
            self::role('custody', self::GROUP_CONTROL, 'عهدة موظفين', 'Employee custody', [$a], '1421'),
            self::role('withholding_tax_receivable', self::GROUP_CONTROL, 'ضريبة خصم وإضافة مستحقة لنا', 'Withholding tax receivable', [$a], '1450'),
            self::role('withholding_tax_payable', self::GROUP_CONTROL, 'ضريبة خصم وإضافة مستحقة للمصلحة', 'Withholding tax payable', [$l], '2420'),
            self::role('income_tax_expense', self::GROUP_CONTROL, 'ضريبة دخل', 'Income tax expense', [$x], '5510'),
            self::role('stamp_duty_payable', self::GROUP_CONTROL, 'ضريبة دمغة مستحقة للمصلحة', 'Stamp duty payable', [$l], '2430'),
            self::role('stamp_duty_expense', self::GROUP_CONTROL, 'ضريبة دمغة', 'Stamp duty expense', [$x], '5520'),
            // Cash-account types (F2.9).
            self::role('cashbox', self::GROUP_CASH_ACCOUNT, 'نوع: صندوق', 'Cash account: cashbox', [$a], '1110'),
            self::role('bank_account', self::GROUP_CASH_ACCOUNT, 'نوع: حساب بنكي', 'Cash account: bank', [$a], '1120'),
            self::role('instapay', self::GROUP_CASH_ACCOUNT, 'نوع: إنستا باي', 'Cash account: InstaPay', [$a], '1130'),
            self::role('vodafone_cash', self::GROUP_CASH_ACCOUNT, 'نوع: فودافون كاش', 'Cash account: Vodafone Cash', [$a], '1130'),
            self::role('wallet', self::GROUP_CASH_ACCOUNT, 'نوع: محفظة إلكترونية', 'Cash account: wallet', [$a], '1130'),
            self::role('card_clearing', self::GROUP_CASH_ACCOUNT, 'نوع: تسوية بطاقات', 'Cash account: card clearing', [$a], '1120'),
            self::role('custody_account', self::GROUP_CASH_ACCOUNT, 'نوع: عهدة', 'Cash account: custody', [$a], '1421'),
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_map(fn (array $role) => $role['key'], self::roles());
    }

    /** @return array{key: string, group: string, name_ar: string, name_en: string, allowed_types: list<string>, default_code: string|null}|null */
    public static function find(string $key): ?array
    {
        foreach (self::roles() as $role) {
            if ($role['key'] === $key) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $allowedTypes
     * @return array{key: string, group: string, name_ar: string, name_en: string, allowed_types: list<string>, default_code: string|null}
     */
    private static function role(string $key, string $group, string $nameAr, string $nameEn, array $allowedTypes, ?string $defaultCode): array
    {
        return [
            'key' => $key,
            'group' => $group,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'allowed_types' => $allowedTypes,
            'default_code' => $defaultCode,
        ];
    }
}
