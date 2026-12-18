{{ __('app.name') }}

{{ __('emails.subscription_ended_heading') }}

{{ __('emails.subscription_ended_greeting', ['name' => $ownerName]) }}

{{ __('emails.subscription_ended_body', ['shop' => $shopName, 'plan' => $planName, 'date' => $endsOn]) }}

{{ __('emails.subscription_ended_contact') }}
