<?php

declare(strict_types=1);

return [
    'verification_subject' => 'Verification code: :code',
    'verification_heading' => 'Confirm your email address',
    'verification_greeting' => 'Hello :name,',
    'verification_body' => 'Use the code below to confirm your email and finish creating your Dukkan account:',
    'verification_expiry' => 'The code is valid for :minutes minutes from this email and can be used once.',
    'verification_ignore' => 'If you did not ask for this code, ignore this email; no account is created without it.',

    'trial_warning_subject' => 'Your :shop trial ends in :days day(s)',
    'trial_warning_heading' => 'Your free trial is ending',
    'trial_warning_greeting' => 'Hello :name,',
    'trial_warning_body' => 'The free trial for :shop ends on :date, in :days day(s). To activate the permanent plan, contact us and send the subscription amount by InstaPay; we will activate your account from the platform console.',
    'trial_warning_after' => 'When the trial ends the shop becomes read-only: all your data and invoices stay exactly as they are, but nothing can be added or edited until the plan is activated. Nothing is deleted.',
    'trial_warning_contact' => 'To activate or for any question, reply to this email.',

    // Subscription reminders (18 Dec 2026).
    'subscription_ending_subject' => ':shop subscription ends in :days days',
    'subscription_ending_heading' => 'Your subscription is ending soon',
    'subscription_ending_greeting' => 'Hello :name,',
    'subscription_ending_body' => 'The subscription for :shop (plan: :plan) ends on :date, in :days days. To renew, transfer the subscription amount over InstaPay and we will renew the plan from the platform console.',
    'subscription_ending_after' => 'After the end date the shop becomes read-only: all your data and invoices stay exactly as they are, and you can open, print and export them, but nothing can be added or changed until it is renewed. Nothing is deleted.',
    'subscription_ending_contact' => 'To renew or for any question, reply to this email.',
    'subscription_ended_subject' => ':shop subscription has ended',
    'subscription_ended_heading' => 'The subscription has ended',
    'subscription_ended_greeting' => 'Hello :name,',
    'subscription_ended_body' => 'The subscription for :shop (plan: :plan) ended on :date. The shop is now read-only: you can sign in, read everything, print and export, but adding and editing are paused until it is renewed.',
    'subscription_ended_contact' => 'To renew, reply to this email and we will renew it from the platform console.',
    'subscription_platform_subject' => 'Subscription alert: :shop — :days days left',
    'subscription_platform_heading' => 'Shop subscription alert',
    'subscription_platform_body' => ':shop (plan: :plan) ends on :date, in :days days. Owner: :email.',
    'subscription_platform_after' => 'From the console: the alerts page lists the shop, and renewing it from the subscribers page (monthly or yearly) extends from the current end date.',
    'subscription_platform_after_ended' => 'The subscription has already ended and the shop is read-only. Renew it from the subscribers page (monthly or yearly) to restore writing.',
];
