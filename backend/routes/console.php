<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('funaos:run-alerts')->hourly();
Schedule::command('funaos:run-recurring')->dailyAt('01:00');
Schedule::command('funaos:run-billing')->dailyAt('02:00');
Schedule::command('funaos:run-depreciation')->monthlyOn(1, '03:00');
