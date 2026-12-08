<?php

use App\Models\LeaveApplication;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('leave:cancel-lapsed', function () {
    $this->info(LeaveApplication::cancelLapsed() . ' lapsed leave application(s) cancelled.');
})->purpose('Cancel pending leave applications whose start date has passed, and tell the officers');

Schedule::command('leave:cancel-lapsed')->dailyAt('00:05');
