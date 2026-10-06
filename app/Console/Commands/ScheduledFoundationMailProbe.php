<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ScheduledFoundationMailProbe extends Command
{
    protected $signature = 'trophy:scheduled-mail-probe';

    protected $description = 'Enqueue an opted-in local capture probe; inert in production';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing']) || ! config('mail.foundation_probe.enabled')) {
            return self::SUCCESS;
        }

        return $this->call('trophy:mail-probe', [
            '--recipient' => config('mail.foundation_probe.recipient'),
            '--authorized' => true,
        ]);
    }
}
