<?php

namespace App\Console\Commands;

use App\Services\Opportunities\OpportunityLifecycle;
use Illuminate\Console\Command;

class ArchiveExpiredOpportunities extends Command
{
    protected $signature = 'trophy:archive-expired-opportunities';

    protected $description = 'Archive opportunities after their final Europe/Belgrade calendar day';

    public function handle(OpportunityLifecycle $lifecycle): int
    {
        $this->info('Archived '.$lifecycle->expire().' expired opportunities.');

        return self::SUCCESS;
    }
}
