<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Hr\Models\Employee;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withSession;

uses(RefreshDatabase::class);

it('uses local labels for catalog, supplier, cash, cheque, and stock cost input refusals', function (int $attempt) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $base = "/businesses/{$business->id}";
    withSession(['locale' => 'ar']);
    $unit = createUnit(['business_id' => $business->id]);
    $warehouse = Warehouse::factory()->create(['business_id' => $business->id]);
    $product = createProduct(['business_id' => $business->id]);
    $cases = [
        ['/products', ['sale_price' => 2], ['sku' => 'كود الصنف', 'category_id' => 'التصنيف', 'base_unit_id' => 'الوحدة الأساسية']],
        ['/parties/suppliers', ['name' => 'QA', 'payment_terms_days' => -1, 'opening_balance' => -1], ['payment_terms_days' => 'مدة السداد بالأيام', 'opening_balance' => 'الرصيد الافتتاحي']],
        ['/units', ['name_ar' => 'اسم جديد', 'symbol' => $unit->symbol], ['symbol' => 'رمز الوحدة']],
        ['/cash-accounts', ['opening_balance' => -1], ['opening_balance' => 'الرصيد الافتتاحي']],
        ['/cheques', ['direction' => 'received'], ['bank_name' => 'اسم البنك', 'customer_id' => 'وارد']],
        ['/inventory/costs', ['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'new_average_cost' => -$attempt], ['new_average_cost' => 'متوسط التكلفة الجديد']],
    ];
    foreach ($cases as [$path, $payload, $fields]) {
        $response = postJson($base.$path, $payload)->assertUnprocessable()->assertJsonValidationErrors(array_keys($fields));
        foreach ($fields as $field => $label) {
            expect($response->json('errors.'.$field.'.0'))->toContain($label);
        }
    }
})->with([1, 2, 3, 4, 5]);

it('rejects malformed employee identifiers without requiring optional fields or changing salary policy', function (int $attempt) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    withSession(['locale' => 'ar']);
    $url = "/businesses/{$business->id}/hr/employees";
    postJson($url, ['name' => 'QA', 'salary' => 0, 'phone' => 'abc', 'national_id' => '123'])
        ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'national_id']);
    expect(Employee::query()->where('business_id', $business->id)->count())->toBe(0);
    postJson($url, ['name' => 'QA', 'salary' => 0, 'phone' => '+٢٠ ١٠١-٢٣٤-٥٦٧٨', 'national_id' => '١٢٣٤٥٦٧٨٩٠١٢٣٤'])
        ->assertRedirect();
    $record = Employee::query()->where('business_id', $business->id)->firstOrFail();
    expect($record->phone)->toBe('+20 101-234-5678')->and($record->national_id)->toBe('12345678901234');
    postJson($url, ['name' => 'QA optional', 'salary' => 0])->assertRedirect();
})->with([1, 2, 3, 4, 5]);

it('uses Arabic audit labels and role descriptions without changing stored action or permission keys', function (int $attempt, string $action, string $label) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    withSession(['locale' => 'ar']);
    $row = AuditLog::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'action' => $action, 'auditable_type' => Business::class, 'auditable_id' => $business->id]);
    get("/businesses/{$business->id}/audit/{$row->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('log.action', $action)->where('log.action_label', $label));
    get("/businesses/{$business->id}/roles")->assertOk()
        ->assertInertia(function ($page): void {
            $catalog = $page->toArray()['props']['catalog'];
            expect(array_keys($catalog))->toBe(array_keys(RoleTemplates::catalog()));
            foreach ($catalog as $permission) {
                expect($permission['description'])->toMatch('/[\x{0600}-\x{06FF}]/u');
            }
        });
})->with([
    [1, 'purchasing.return_posted', 'ترحيل مرتجع مشتريات'],
    [2, 'sales.order_fulfilled', 'تنفيذ أمر بيع'],
    [3, 'products.restored', 'إعادة تفعيل صنف'],
    [4, 'stock.cost_adjusted', 'تعديل تكلفة المخزون'],
    [5, 'tax.vat_return_filed', 'تسجيل إقرار القيمة المضافة كمقدّم'],
]);
