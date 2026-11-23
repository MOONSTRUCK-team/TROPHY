<?php

namespace App\Jobs;

use App\Mail\OpportunityOutcomeMail;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\MailTransports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendOpportunityOutcome implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 30];

    public function __construct(public int $opportunityId, public int $version) {}

    public function handle(): void
    {
        $record = Opportunity::find($this->opportunityId);
        $mentor = $record ? User::find($record->created_by) : null;
        if (! $mentor?->isActive() || ! $record->reviewed_at || $record->content_version < $this->version) {
            return;
        }
        $mailer = config('mail.default');
        if (! in_array(config('mail.mailers.'.$mailer.'.transport'), MailTransports::DELIVERABLE, true)
            && ! app()->environment('testing')) {
            throw new \RuntimeException('Opportunity notification requires a deliverable mail transport.');
        }
        try {
            Mail::to($mentor->email)->send(new OpportunityOutcomeMail($record->title,
                $record->published_at ? 'approved' : 'rejected', $record->review_message));
        } catch (\Throwable) {
            throw new \RuntimeException('Opportunity review email submission failed.');
        }
    }
}
