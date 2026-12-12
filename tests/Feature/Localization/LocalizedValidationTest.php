<?php

declare(strict_types=1);

use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

it('uses local labels for catalog, supplier, cash, cheque, and stock cost input refusals', function (int $attempt) {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $base = "/businesses/{$business->id}";
    $this->withSession(['locale' => 'ar']);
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
