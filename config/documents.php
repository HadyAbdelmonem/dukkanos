<?php

declare(strict_types=1);

// Printed-document switches (18 Dec 2026).
//
// show_tax: whether the printed/PDF documents carry the tax block —
// the VAT line, the tax registration numbers, the "ضريبية" wording and
// the «الصافي قبل الضريبة» row. Off by default: the shop asked for a
// plain invoice. The tax engine itself is untouched; flipping this to
// true brings the tax version back from the same template.
return [
    'show_tax' => env('DOCUMENTS_SHOW_TAX', false),

    // The platform line in the footer of every printed document.
    'platform_name' => 'شركة دكان',
    'platform_phone' => '01099010805',
];
