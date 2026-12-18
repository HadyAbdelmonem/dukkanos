<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired report export files are pruned hourly (F10.4, E10.9).
Schedule::command('report-exports:prune')->hourly();

// Alert rules are evaluated hourly (F10.5, E10.6): the run
// is idempotent, so a missed or doubled run is harmless.
Schedule::command('alerts:evaluate')->hourly();

// Owner digests are sent hourly (F10.7, E10.8): each
// recipient is due only in their scheduled hour, and a
// period is never sent twice (delivery row).
Schedule::command('digest:send')->hourly();

// Hourly backups (F12.11, E12.9–E12.11): one recoverable restore
// point per hour per enabled tenant, with catch-up for missed hours.
Schedule::command('backups:run')->hourly();

// Monthly depreciation (F11.5, D9): on the 1st of each month
// the previous month's straight-line depreciation is posted
// for every business. The run is idempotent (a month is never
// depreciated twice), so a missed or doubled run is harmless.
Schedule::command('assets:depreciate')->monthlyOn(1, '02:00');

// E-invoice retries (F13.4, E13.5): submitted-but-not-cleared
// ETA submissions are retried hourly with their stored
// payload. The run is idempotent, so a missed or doubled
// run is harmless.
Schedule::command('einvoice:retry-submissions')->hourly();

// Login/device history retention (Phase 21, F21.3): 90 days by
// default, pruned daily. Idempotent.
Schedule::command('login-history:prune')->daily();

// Trial warnings (18 Dec 2026): the 3-day and last-day emails. Each
// shop is stamped when its warning goes out, so a doubled or missed
// 15-minute run never sends a second copy.
Schedule::command('trials:warn')->everyFifteenMinutes()->withoutOverlapping();

// Subscription reminders (18 Dec 2026): three days before the paid
// period ends and on the end date, to the shop owner and the platform
// owner. Stamped per business, so a missed or doubled run is harmless.
Schedule::command('subscriptions:warn')->everyFifteenMinutes()->withoutOverlapping();
