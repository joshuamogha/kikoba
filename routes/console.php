<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('loans:mark-overdue')->daily();
Schedule::command('loans:notify-due')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('sms:refresh-status')->everyTenMinutes()->withoutOverlapping();
Schedule::command('sms:balance')->daily();
