<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ __('members.mail_subject', ['shop' => $shopName]) }}</title>
</head>
<body style="font-family: sans-serif; direction: rtl; text-align: right; color: #111827; background: #f4f7fa; margin: 0; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 24px;">
        <p style="font-size: 13px; color: #64748b; margin: 0 0 8px;">Dukkan</p>
        <h1 style="font-size: 20px; margin: 0 0 12px;">{{ __('members.mail_heading', ['shop' => $shopName]) }}</h1>
        <p style="font-size: 15px; line-height: 1.8; margin: 0 0 12px;">
            {{ __('members.mail_body', ['inviter' => $inviterName, 'shop' => $shopName, 'role' => $roleLabel]) }}
        </p>
        <p style="font-size: 14px; color: #475569; margin: 0 0 20px;">
            {{ __('members.mail_email_label') }}: <span dir="ltr">{{ $inviteeEmail }}</span><br>
            {{ __('members.mail_expires', ['date' => $expiresOn]) }}
        </p>
        <p style="margin: 0 0 20px;">
            <a href="{{ $acceptUrl }}" style="display: inline-block; background: #0f172a; color: #ffffff; text-decoration: none; font-weight: 600; border-radius: 8px; padding: 10px 20px;">
                {{ __('members.mail_button') }}
            </a>
        </p>
        <p style="font-size: 13px; color: #64748b; line-height: 1.7; margin: 0;">
            {{ __('members.mail_fallback') }}<br>
            <span dir="ltr" style="word-break: break-all;">{{ $acceptUrl }}</span>
        </p>
        <p style="font-size: 13px; color: #64748b; margin: 16px 0 0;">{{ __('members.mail_ignore') }}</p>
    </div>
</body>
</html>
