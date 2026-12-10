<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
Schedule::command('grisa:purge-files')->daily();
Schedule::command('grisaid:backup --label=auto --keep=14')->dailyAt('02:00')->withoutOverlapping(30);
Schedule::command('grisaid:backup --label=auto --keep=14 --files')->weeklyOn(0, '03:00')->withoutOverlapping(60);
