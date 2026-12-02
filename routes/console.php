<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Rent and the other recurring payments make their vouchers on their day (finance decision of 2026-11-24).
Schedule::command('payments:recurring')->dailyAt('06:00')->withoutOverlapping();

// The staff register follows HC HR's employees and contracts (finance request of 2026-12-02).
Schedule::command('hr:sync-staff')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
