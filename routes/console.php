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
