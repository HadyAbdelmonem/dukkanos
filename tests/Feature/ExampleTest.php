<?php

use function Pest\Laravel\get;

// Settings/rest Batch C: the root is not a public showcase page —
// guests are redirected to login (auth users to their businesses,
// covered in SettingsRestBatchCTest).
test('the root redirects guests to login', function () {
    get('/')->assertRedirect('/login');
});
