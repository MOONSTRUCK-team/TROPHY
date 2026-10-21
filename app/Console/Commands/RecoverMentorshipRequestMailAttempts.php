<?php

namespace App\Console\Commands;

use App\Models\MentorshipRequestMailAttempt;
use App\Services\MentorshipRequests\MentorshipRequestMailDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RecoverMentorshipRequestMailAttempts extends Command
{
    protected $signature = 'mentorship-requests:recover-mail-attempts {--attempt=} {--limit=}';

    protected $description = 'Recover due failed enqueues using original request mail events (maximum 100).';

    public function handle(MentorshipRequestMailDelivery $delivery): int
    {
        $id = $this->option('attempt');
        $limit = $this->option('limit');
        if (($id && ($limit !== null || ! Str::isUuid($id))) || (! $id && (! ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 100))) {
            $this->error('Specify either --attempt=<uuid> or --limit=1..100.');

            return self::INVALID;
        }
        $ids = $id ? [$id] : MentorshipRequestMailAttempt::where('status', 'failed')->where('failure_stage', 'enqueue')
            ->where('enqueue_attempts', '<', 3)->where('next_enqueue_at', '<=', now())->orderBy('next_enqueue_at')->limit((int) $limit)->pluck('id');
        foreach ($ids as $attemptId) {
            $delivery->enqueue($attemptId);
        }
        $this->info('Recovery checked original attempts; inspect persisted transport status.');

        return self::SUCCESS;
    }
}
