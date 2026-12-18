<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ __('emails.verification_heading') }}</title>
</head>
<body style="font-family: sans-serif; direction: rtl; text-align: right; color: #111827; background: #f4f7fa; margin: 0; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 24px;">
        <p style="font-size: 13px; color: #64748b; margin: 0 0 8px;">{{ __('app.name') }}</p>
        <h1 style="font-size: 20px; margin: 0 0 12px;">{{ __('emails.verification_heading') }}</h1>
        <p style="font-size: 15px; line-height: 1.8; margin: 0 0 12px;">
            {{ __('emails.verification_greeting', ['name' => $recipientName]) }}
        </p>
        <p style="font-size: 15px; line-height: 1.8; margin: 0 0 16px;">
            {{ __('emails.verification_body') }}
        </p>
        <p dir="ltr" style="margin: 0 0 16px; text-align: center; font-size: 34px; font-weight: 700; letter-spacing: 10px; color: #0f172a; background: #f1f5f9; border-radius: 8px; padding: 16px 8px;">
            {{ $code }}
        </p>
        <p style="font-size: 14px; color: #475569; line-height: 1.8; margin: 0 0 16px;">
            {{ __('emails.verification_expiry', ['minutes' => $expiresInMinutes]) }}
        </p>
        <p style="font-size: 13px; color: #64748b; line-height: 1.7; margin: 0;">
            {{ __('emails.verification_ignore') }}
        </p>
    </div>
</body>
</html>
