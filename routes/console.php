<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('trophy:scheduled-mail-probe')->everyMinute()
    ->environments(['local', 'testing'])
    ->when(fn () => (bool) config('mail.foundation_probe.enabled'));

Schedule::command('trophy:process-mentorship-requests')->hourly()->withoutOverlapping(5);
Schedule::command('trophy:archive-expired-opportunities')->everyMinute()->withoutOverlapping(5);
