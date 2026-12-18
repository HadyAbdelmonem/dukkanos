{{ __('app.name') }}

{{ __('emails.trial_warning_heading') }}

{{ __('emails.trial_warning_greeting', ['name' => $ownerName]) }}

{{ __('emails.trial_warning_body', ['shop' => $shopName, 'date' => $endsOn, 'days' => (string) $daysLeft]) }}

{{ __('emails.trial_warning_after') }}

{{ __('emails.trial_warning_contact') }}
