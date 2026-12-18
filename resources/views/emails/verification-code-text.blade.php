{{ __('app.name') }}

{{ __('emails.verification_heading') }}

{{ __('emails.verification_greeting', ['name' => $recipientName]) }}

{{ __('emails.verification_body') }}

{{ $code }}

{{ __('emails.verification_expiry', ['minutes' => $expiresInMinutes]) }}

{{ __('emails.verification_ignore') }}
