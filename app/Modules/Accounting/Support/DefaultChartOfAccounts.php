<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\ChartOfAccount;

/**
 * The Egyptian-friendly default chart template
 * (F4.1, plan §0.8): 38 accounts. `parent` is a
 * code, resolved to the parent row at seed time.
 * The normal balance is explicit per account —
 * Sales Returns, Discounts and Owner Drawings
 * are the contra cases.
 */
final class DefaultChartOfAccounts
{
    /**
     * @return list<array{code: string, parent: string|null, name_ar: string, name_en: string, account_type: string, normal_balance: string}>
     */
    public static function accounts(): array
    {
        $a = ChartOfAccount::TYPE_ASSET;
        $l = ChartOfAccount::TYPE_LIABILITY;
        $e = ChartOfAccount::TYPE_EQUITY;
        $r = ChartOfAccount::TYPE_REVENUE;
        $x = ChartOfAccount::TYPE_EXPENSE;
        $d = ChartOfAccount::NORMAL_DEBIT;
        $c = ChartOfAccount::NORMAL_CREDIT;

        return [
            ['code' => '1000', 'parent' => null, 'name_ar' => 'الأصول', 'name_en' => 'Assets', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1100', 'parent' => '1000', 'name_ar' => 'النقدية والبنوك', 'name_en' => 'Cash and bank', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1110', 'parent' => '1100', 'name_ar' => 'الصندوق الرئيسي', 'name_en' => 'Main cashbox', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1120', 'parent' => '1100', 'name_ar' => 'البنك', 'name_en' => 'Bank', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1130', 'parent' => '1100', 'name_ar' => 'المحافظ الإلكترونية', 'name_en' => 'E-wallets', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1200', 'parent' => '1000', 'name_ar' => 'العملاء', 'name_en' => 'Receivables', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1210', 'parent' => '1200', 'name_ar' => 'عملاء', 'name_en' => 'Customers', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1300', 'parent' => '1000', 'name_ar' => 'المخزون', 'name_en' => 'Inventory', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1310', 'parent' => '1300', 'name_ar' => 'مخزون البضائع', 'name_en' => 'Merchandise inventory', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1400', 'parent' => '1000', 'name_ar' => 'مدفوعات مقدمة وأرصدة مدينة أخرى', 'name_en' => 'Advances and other receivables', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1410', 'parent' => '1400', 'name_ar' => 'دفعات مقدمة للموردين', 'name_en' => 'Supplier advances', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1420', 'parent' => '1400', 'name_ar' => 'سلف وعهد موظفين', 'name_en' => 'Employee advances and custody', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1421', 'parent' => '1420', 'name_ar' => 'عهدة موظفين', 'name_en' => 'Employee custody', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1422', 'parent' => '1420', 'name_ar' => 'سلف موظفين', 'name_en' => 'Employee advances', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1430', 'parent' => '1400', 'name_ar' => 'شيكات تحت التحصيل', 'name_en' => 'Cheques under collection', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1440', 'parent' => '1400', 'name_ar' => 'تحويلات قيد التنفيذ', 'name_en' => 'In-transit transfers', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1450', 'parent' => '1400', 'name_ar' => 'ضريبة خصم وإضافة مستحقة لنا', 'name_en' => 'Withholding tax receivable', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1510', 'parent' => '1000', 'name_ar' => 'ضريبة القيمة المضافة — مدخلات', 'name_en' => 'VAT input', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1550', 'parent' => '1000', 'name_ar' => 'تسوية تكاليف الشحن', 'name_en' => 'Landed cost clearing', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1600', 'parent' => '1000', 'name_ar' => 'الأصول الثابتة', 'name_en' => 'Fixed assets', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1610', 'parent' => '1600', 'name_ar' => 'سيارات ومركبات', 'name_en' => 'Vehicles', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1620', 'parent' => '1600', 'name_ar' => 'معدات وآلات', 'name_en' => 'Equipment & machinery', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1630', 'parent' => '1600', 'name_ar' => 'أثاث وتجهيزات', 'name_en' => 'Furniture & fixtures', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1640', 'parent' => '1600', 'name_ar' => 'أجهزة حاسب وبرمجيات', 'name_en' => 'Computers & software', 'account_type' => $a, 'normal_balance' => $d],
            ['code' => '1690', 'parent' => '1600', 'name_ar' => 'مجمع إهلاك الأصول الثابتة', 'name_en' => 'Accumulated depreciation', 'account_type' => $a, 'normal_balance' => $c],
            ['code' => '2000', 'parent' => null, 'name_ar' => 'الالتزامات', 'name_en' => 'Liabilities', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2100', 'parent' => '2000', 'name_ar' => 'الموردون', 'name_en' => 'Payables', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2110', 'parent' => '2100', 'name_ar' => 'موردون', 'name_en' => 'Suppliers', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2120', 'parent' => '2100', 'name_ar' => 'مصروفات مستحقة', 'name_en' => 'Accrued expenses', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2130', 'parent' => '2100', 'name_ar' => 'رواتب مستحقة', 'name_en' => 'Salaries payable', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2200', 'parent' => '2000', 'name_ar' => 'دفعات مقدمة من العملاء', 'name_en' => 'Customer advances', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2210', 'parent' => '2200', 'name_ar' => 'دفعات عملاء مقدمة', 'name_en' => 'Customer deposits', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2300', 'parent' => '2000', 'name_ar' => 'شيكات مستحقة الدفع', 'name_en' => 'Cheques payable', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2410', 'parent' => '2000', 'name_ar' => 'ضريبة القيمة المضافة — مخرجات', 'name_en' => 'VAT output', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2420', 'parent' => '2000', 'name_ar' => 'ضريبة خصم وإضافة مستحقة للمصلحة', 'name_en' => 'Withholding tax payable', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '2430', 'parent' => '2000', 'name_ar' => 'ضريبة دمغة مستحقة للمصلحة', 'name_en' => 'Stamp duty payable', 'account_type' => $l, 'normal_balance' => $c],
            ['code' => '3000', 'parent' => null, 'name_ar' => 'حقوق الملكية', 'name_en' => 'Equity', 'account_type' => $e, 'normal_balance' => $c],
            ['code' => '3100', 'parent' => '3000', 'name_ar' => 'رأس المال', 'name_en' => 'Owner capital', 'account_type' => $e, 'normal_balance' => $c],
            ['code' => '3200', 'parent' => '3000', 'name_ar' => 'مسحوبات المالك', 'name_en' => 'Owner drawings', 'account_type' => $e, 'normal_balance' => $d],
            ['code' => '3300', 'parent' => '3000', 'name_ar' => 'حساب التسوية الافتتاحية', 'name_en' => 'Opening balance equity', 'account_type' => $e, 'normal_balance' => $c],
            ['code' => '3400', 'parent' => '3000', 'name_ar' => 'أرباح محتجزة', 'name_en' => 'Retained earnings', 'account_type' => $e, 'normal_balance' => $c],
            ['code' => '4000', 'parent' => null, 'name_ar' => 'الإيرادات', 'name_en' => 'Revenue', 'account_type' => $r, 'normal_balance' => $c],
            ['code' => '4100', 'parent' => '4000', 'name_ar' => 'المبيعات', 'name_en' => 'Sales', 'account_type' => $r, 'normal_balance' => $c],
            ['code' => '4200', 'parent' => '4000', 'name_ar' => 'مردودات المبيعات', 'name_en' => 'Sales returns', 'account_type' => $r, 'normal_balance' => $d],
            ['code' => '4300', 'parent' => '4000', 'name_ar' => 'خصومات ممنوحة', 'name_en' => 'Discounts allowed', 'account_type' => $r, 'normal_balance' => $d],
            ['code' => '4400', 'parent' => '4000', 'name_ar' => 'أرباح فروق عملة', 'name_en' => 'FX gains', 'account_type' => $r, 'normal_balance' => $c],
            ['code' => '4500', 'parent' => '4000', 'name_ar' => 'إيرادات أخرى', 'name_en' => 'Other income', 'account_type' => $r, 'normal_balance' => $c],
            ['code' => '5000', 'parent' => null, 'name_ar' => 'المصروفات', 'name_en' => 'Expenses', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5100', 'parent' => '5000', 'name_ar' => 'تكلفة البضاعة المباعة', 'name_en' => 'Cost of goods sold', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5200', 'parent' => '5000', 'name_ar' => 'المصروفات التشغيلية', 'name_en' => 'Operating expenses', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5210', 'parent' => '5200', 'name_ar' => 'إيجار', 'name_en' => 'Rent', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5220', 'parent' => '5200', 'name_ar' => 'كهرباء ومياه ومرافق', 'name_en' => 'Utilities', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5230', 'parent' => '5200', 'name_ar' => 'رواتب وأجور', 'name_en' => 'Salaries & wages', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5240', 'parent' => '5200', 'name_ar' => 'نقل ومواصلات', 'name_en' => 'Transport & fuel', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5250', 'parent' => '5200', 'name_ar' => 'مستلزمات وقرطاسية', 'name_en' => 'Supplies & stationery', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5260', 'parent' => '5200', 'name_ar' => 'صيانة وإصلاح', 'name_en' => 'Maintenance & repairs', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5270', 'parent' => '5200', 'name_ar' => 'تسويق وإعلان', 'name_en' => 'Marketing & advertising', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5280', 'parent' => '5200', 'name_ar' => 'اتصالات وإنترنت', 'name_en' => 'Communications & internet', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5290', 'parent' => '5200', 'name_ar' => 'مصروفات أخرى', 'name_en' => 'Other expenses', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5310', 'parent' => '5200', 'name_ar' => 'إهلاك الأصول الثابتة', 'name_en' => 'Depreciation expense', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5320', 'parent' => '5200', 'name_ar' => 'خسائر التصرف في الأصول', 'name_en' => 'Loss on disposal of assets', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5500', 'parent' => '5000', 'name_ar' => 'الضرائب', 'name_en' => 'Taxes', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5510', 'parent' => '5500', 'name_ar' => 'ضريبة دخل', 'name_en' => 'Income tax expense', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5520', 'parent' => '5500', 'name_ar' => 'ضريبة دمغة', 'name_en' => 'Stamp duty expense', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5300', 'parent' => '5000', 'name_ar' => 'تسويات المخزون', 'name_en' => 'Inventory adjustments', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5400', 'parent' => '5000', 'name_ar' => 'خسائر فروق عملة', 'name_en' => 'FX losses', 'account_type' => $x, 'normal_balance' => $d],
            ['code' => '5410', 'parent' => '5000', 'name_ar' => 'فروق مطابقة نقدية', 'name_en' => 'Cash reconciliation differences', 'account_type' => $x, 'normal_balance' => $d],
        ];
    }
}
