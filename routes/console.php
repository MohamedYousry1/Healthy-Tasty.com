<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reservations:release')->everyMinute();
Schedule::command('flash-sales:sync-status')->everyMinute();
Schedule::command('catalog:rebuild-best-selling')->everyFifteenMinutes();
Schedule::command('inventory:expire-batches')->dailyAt('00:10')->timezone('Africa/Cairo');
Schedule::command('inventory:alerts')->dailyAt('08:00')->timezone('Africa/Cairo');
