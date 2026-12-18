{{ __('app.name') }} — {{ __('platform.console') }}

{{ __('emails.subscription_platform_heading') }}

{{ __('emails.subscription_platform_body', ['shop' => $shopName, 'plan' => $planName, 'email' => $ownerEmail, 'date' => $endsOn, 'days' => (string) $daysLeft]) }}

{{ $ended ? __('emails.subscription_platform_after_ended') : __('emails.subscription_platform_after') }}
