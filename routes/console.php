<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('db:backup-all --keep=24')
    ->hourly()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/database-backups.log'));

Schedule::command('db:sync-offline')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/database-backups.log'));
