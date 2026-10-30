<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (app()->environment(['local', 'testing']) && config('mail.foundation_probe.enabled')) {
    Schedule::command('trophy:scheduled-mail-probe')->everyMinute();
}

Schedule::command('trophy:process-mentorship-requests')->hourly()->withoutOverlapping(5);
