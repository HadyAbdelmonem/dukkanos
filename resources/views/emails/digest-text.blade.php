{{ $subject }}

@if ($payload['has_estimates'] ?? false)
{{ __('estimates.badge') }} — {{ __('estimates.digest_estimates') }}

@endif
{{ $whatsappText }}

{{ __('digest.whatsapp_note') }}
