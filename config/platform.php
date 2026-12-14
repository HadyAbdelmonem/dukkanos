<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Platform owner email (Phase 17, F17.1)
    |--------------------------------------------------------------------------
    |
    | The account PlatformOwnerSeeder grants `is_platform_owner`
    | to. Set PLATFORM_OWNER_EMAIL in the environment and run the
    | seeder explicitly; there is no UI or endpoint for this.
    |
    */
    'owner_email' => env('PLATFORM_OWNER_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Shop address (Phase 18, F18.1–F18.7, P18-ADR-01)
    |--------------------------------------------------------------------------
    |
    | No wildcard TLS on the current hosting, so each shop is
    | addressed by a path prefix: /s/<slug>. The slug lives in
    | `businesses.subdomain` and ResolveShopSlug is the same
    | middleware contract a subdomain would use. A renamed shop's
    | old slug redirects to the new address for this many days.
    |
    */
    'shop_address_prefix' => env('SHOP_ADDRESS_PREFIX', 's'),

    /*
    | The domain a shop's own subdomain lives under
    | (`<slug>.<domain>`). Sign-in on that host lands on the
    | shop's dashboard (F18.4). Empty disables the host rule
    | and keeps the path address as the only one.
    */
    'shop_address_domain' => env('SHOP_ADDRESS_DOMAIN', 'dukkan.dpdns.org'),
    'slug_redirect_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Invitations (Phase 19, F19.1/F19.6)
    |--------------------------------------------------------------------------
    |
    | An invitation link lives this many days; resend issues a new
    | token (the old one stops working) and is rate-limited per
    | invited email and per business so the endpoint cannot be
    | used to spam an inbox or burn the mail provider quota.
    |
    */
    'invitation_expiry_days' => (int) env('INVITATION_EXPIRY_DAYS', 7),
    'invitation_resend_per_email_per_hour' => 5,
    'invitation_resend_per_business_per_hour' => 30,

    /*
    |--------------------------------------------------------------------------
    | Login history (Phase 21, F21.3)
    |--------------------------------------------------------------------------
    |
    | Device/login history is kept this many days so the shop
    | owner can answer "which device was that" after a session
    | expires, then pruned daily (`login-history:prune`). IP and
    | device data must not accumulate beyond the window.
    |
    */
    'login_history_retention_days' => (int) env('LOGIN_HISTORY_RETENTION_DAYS', 90),
];
