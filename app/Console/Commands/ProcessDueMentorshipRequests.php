<?php

namespace App\Console\Commands;

use App\Services\MentorshipRequests\ProcessDueMentorshipRequests as Processor;
use Illuminate\Console\Command;

class ProcessDueMentorshipRequests extends Command
{
    protected $signature = 'trophy:process-mentorship-requests {--limit=100}';

    protected $description = 'Process a bounded batch of due mentorship expiries before reminders.';

    public function handle(Processor $processor): int
    {
        $limit = $this->option('limit');
        if (! ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 100) {
            $this->error('Limit must be between 1 and 100.');

            return self::INVALID;
        }
        $result = $processor->execute((int) $limit);
        $this->info('Expired: '.$result['expired'].'; reminders reserved: '.$result['reminded']);

        return self::SUCCESS;
    }
}
