<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Attachments (F2.7)
    |--------------------------------------------------------------------------
    |
    | The single source of truth for what may be uploaded. Kinds are
    | matched by the file's real MIME (finfo) first, then by
    | extension; the per-kind max is enforced in addition to the
    | request-level hard ceiling. Images are rejected above 5 MB
    | and PDFs above 10 MB — the owner can adjust these here.
    |
    */

    'disk' => 'local',

    // Hard ceiling for any single upload, in kilobytes.
    'max_kb' => 10240,

    // Minutes a signed download URL stays valid.
    'signed_url_minutes' => 30,

    'kinds' => [
        'image' => [
            'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
            'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
            'max_kb' => 5120,
        ],
        'pdf' => [
            'extensions' => ['pdf'],
            'mimes' => ['application/pdf'],
            'max_kb' => 10240,
        ],
    ],
];
