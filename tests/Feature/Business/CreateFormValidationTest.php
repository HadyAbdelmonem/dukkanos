<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

// Fix prompt v3, item 1: the create forms carry `novalidate` and no
// `required` attributes, so an empty submit reaches the server and the
// FormRequest answers 422 with Arabic messages (never the browser's
// English tooltip).
it('returns a 422 with Arabic messages for empty create posts', function () {
    $user = actingAsOwner();
    $business = createBusinessFor($user);
    $id = $business->getKey();

    $cases = [
        ["/businesses/{$id}/products", ['name_ar', 'category_id', 'sku']],
        ["/businesses/{$id}/parties/customers", ['name']],
        ["/businesses/{$id}/cash-accounts", ['name_ar', 'name_en', 'type', 'currency']],
    ];

    foreach ($cases as [$url, $fields]) {
        $response = postJson($url, []);

        $response->assertStatus(422)->assertJsonValidationErrors($fields);

        foreach ($fields as $field) {
            $message = (string) $response->json("errors.{$field}.0");

            expect($message)->not->toBe('')
                ->and(preg_match('/\p{Arabic}/u', $message))->toBe(1);
        }
    }
});
