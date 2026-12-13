<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reelforge:recover-leases')->everyMinute();
Schedule::command('reelforge:cleanup')->daily();
Schedule::command('reelforge:backup')->dailyAt('03:00');
