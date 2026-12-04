<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | ETA e-invoicing endpoints (F13.4)
    |--------------------------------------------------------------------------
    |
    | The verified ETA endpoints (secondary sources, 4 Dec 2026 —
    | the ETA portal itself was not checked). The identity
    | provider issues OAuth2 client_credentials tokens; the
    | invoicing API takes the signed JSON documents. The
    | e-receipt production endpoint is intentionally NOT listed
    | here — its base URL was not verified from the official
    | docs, and no URL is guessed. The real gateway refuses the
    | e-receipt channel until it is configured.
    |
    */
    'identity_url' => env('ETA_IDENTITY_URL', 'https://id.eta.gov.eg/connect/token'),
    'api_base_sandbox' => env('ETA_API_BASE_SANDBOX', 'https://sdk.invoicing.eta.gov.eg'),
    'api_base_production' => env('ETA_API_BASE_PRODUCTION', 'https://api.invoicing.eta.gov.eg'),
    'ereceipt_api_base' => env('ETA_ERECEIPT_API_BASE', null),

    // How many times a submitted-but-not-cleared submission is
    // retried before it is left for a human to look at.
    'max_attempts' => (int) env('ETA_MAX_ATTEMPTS', 5),

    /*
    |--------------------------------------------------------------------------
    | The real gateway switch
    |--------------------------------------------------------------------------
    |
    | The fake gateway (in-memory, deterministic) runs until this
    | is explicitly enabled — even with a connection configured.
    | The real gateway talks to the ETA identity provider and the
    | invoicing API over the network; enable it only once the
    | shop's own ETA credentials are configured and the preprod
    | sandbox has been tried by hand.
    |
    */
    'use_real_gateway' => (bool) env('ETA_USE_REAL_GATEWAY', false),
];
