<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Owner 2FA enforcement (F2.2)
    |--------------------------------------------------------------------------
    |
    | When true, owners without two-factor authentication are redirected
    | to enrollment after login and on every protected route, until they
    | enroll. Phase 0 decision D-04: enforcement is a setting, on by
    | default.
    |
    */
    'owner_enforced' => env('TWO_FACTOR_OWNER_ENFORCED', true),
];
