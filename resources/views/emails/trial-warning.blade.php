<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ __('emails.trial_warning_heading') }}</title>
</head>
<body style="font-family: sans-serif; direction: rtl; text-align: right; color: #111827; background: #f4f7fa; margin: 0; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 24px;">
        <p style="font-size: 13px; color: #64748b; margin: 0 0 8px;">{{ __('app.name') }}</p>
        <h1 style="font-size: 20px; margin: 0 0 12px;">{{ __('emails.trial_warning_heading') }}</h1>
        <p style="font-size: 15px; line-height: 1.8; margin: 0 0 12px;">
            {{ __('emails.trial_warning_greeting', ['name' => $ownerName]) }}
        </p>
        <p style="font-size: 15px; line-height: 1.8; margin: 0 0 12px;">
            {{ __('emails.trial_warning_body', ['shop' => $shopName, 'date' => $endsOn, 'days' => (string) $daysLeft]) }}
        </p>
        <p style="font-size: 14px; color: #475569; line-height: 1.8; margin: 0 0 16px;">
            {{ __('emails.trial_warning_after') }}
        </p>
        <p style="font-size: 14px; color: #475569; line-height: 1.8; margin: 0;">
            {{ __('emails.trial_warning_contact') }}
        </p>
    </div>
</body>
</html>
