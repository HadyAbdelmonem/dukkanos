<?php

/*
|--------------------------------------------------------------------------
| Branch settings allowlist (F2.3)
|--------------------------------------------------------------------------
|
| `branch_settings` is a key-value table; keys are registered by the
| features that need them. Only keys listed here may be written through
| `SetBranchSettingAction` (and its Form Request).
|
| Currently registered:
| - `timezone`: a branch timezone override (IANA identifier). Absent =
|   inherit the business timezone.
|
| F12.2 (printing) registers the next keys (printer name, receipt
| header/footer) when it arrives.
|
*/

return [
    'allowed_keys' => [
        'timezone',
    ],
];
