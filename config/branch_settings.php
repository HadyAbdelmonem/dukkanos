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

    /*
     * Typed metadata per allowed key (Settings/rest Batch B): the
     * branch page renders an Arabic label, a hint and a typed input
     * (select / number / checkbox / text) from this, and the Form
     * Request validates the value against the declared type.
     * `options_source` names a backend-provided option list;
     * `options` may instead carry a fixed value list.
     */
    'definitions' => [
        'timezone' => [
            'type' => 'select',
            'label_key' => 'business.branch_setting_timezone',
            'hint_key' => 'business.branch_setting_timezone_hint',
            'options_source' => 'timezones',
        ],
    ],
];
