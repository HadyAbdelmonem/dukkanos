{{ __('app.name') }}

{{ __('emails.subscription_ending_heading') }}

{{ __('emails.subscription_ending_greeting', ['name' => $ownerName]) }}

{{ __('emails.subscription_ending_body', ['shop' => $shopName, 'plan' => $planName, 'date' => $endsOn, 'days' => (string) $daysLeft]) }}

{{ __('emails.subscription_ending_after') }}

{{ __('emails.subscription_ending_contact') }}
