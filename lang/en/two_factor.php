<?php

declare(strict_types=1);

return [
    'required' => 'Two-factor authentication is required to complete this action.',
    'invalid_code' => 'The code is incorrect or expired. Try again.',
    'throttle' => 'Too many attempts. Try again in :seconds seconds.',

    'enroll_title' => 'Enable two-factor authentication',
    'enroll_help' => 'Scan the QR code with an Authenticator app (such as Google Authenticator) or enter the secret manually, then enter the current 6-digit code to confirm.',
    'secret_label' => 'Secret (for manual entry)',
    'secret_help' => 'Keep this secret somewhere safe. It will not be shown again after confirmation.',
    'code_label' => '6-digit code',
    'confirm' => 'Confirm activation',

    'challenge_title' => 'Two-factor authentication',
    'challenge_help' => 'Enter the current code from your Authenticator app, or one of your recovery codes.',
    'recovery_code_hint' => 'A recovery code is 10 characters in the form XXXXX-XXXXX and works once.',
    'verify' => 'Verify',

    'manage_title' => 'Two-factor authentication',
    'manage_help' => 'Two-factor authentication adds a layer of protection to your account: after your password, a code from your Authenticator app is required.',
    'status_enabled' => 'Enabled',
    'status_disabled' => 'Disabled',
    'enabled_since' => 'Enabled since',
    'recovery_codes_remaining' => 'Recovery codes remaining',
    'disable' => 'Disable two-factor authentication',
    'disable_help' => 'Disabling two-factor authentication removes the extra protection from your account. Your current password is required.',
    'disable_confirm' => 'Are you sure you want to disable two-factor authentication?',
    'regenerate' => 'Generate new recovery codes',
    'regenerate_help' => 'Generating new codes invalidates the old ones immediately. Your current password is required.',
    'current_password' => 'Current password',

    'recovery_codes_title' => 'Recovery codes',
    'recovery_codes_warning' => 'Store these codes somewhere safe. Each code works once only, and they will not be shown again.',
    'done' => 'Done',

    'enabled_success' => 'Two-factor authentication has been enabled.',
    'disabled_success' => 'Two-factor authentication has been disabled.',
    'regenerated_success' => 'New recovery codes have been generated.',
    'copy_codes' => 'Copy codes',
    'codes_copied' => 'Copied',
    'download_codes' => 'Download codes',
];
