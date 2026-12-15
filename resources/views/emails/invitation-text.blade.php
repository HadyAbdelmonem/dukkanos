Dukkan

{{ __('members.mail_heading', ['shop' => $shopName]) }}

{{ __('members.mail_body', ['inviter' => $inviterName, 'shop' => $shopName, 'role' => $roleLabel]) }}

{{ __('members.mail_email_label') }}: {{ $inviteeEmail }}
{{ __('members.mail_expires', ['date' => $expiresOn]) }}

{{ __('members.mail_button') }}:
{{ $acceptUrl }}

{{ __('members.mail_ignore') }}
