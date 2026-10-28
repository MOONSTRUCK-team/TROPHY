<?php

namespace App\Jobs;

use App\Models\MentorshipRequestMailAttempt;
use App\Services\MentorshipRequests\MentorshipRequestMailDelivery;
use App\Support\MailTransports;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendMentorshipRequestMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [10, 30];

    public function __construct(public string $attemptId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        try {
            $delivery = app(MentorshipRequestMailDelivery::class);
            $delivery->withLockedAttempt($this->attemptId, function ($attempt, $request, $context) use ($delivery) {
                if ($attempt->status !== 'queued') {
                    return;
                }
                $mail = $delivery->mail($attempt, $request, $context);
                if (! $mail) {
                    $delivery->cancel($attempt);

                    return;
                }
                $mailer = config('mail.default');
                if (! in_array(config("mail.mailers.$mailer.transport"), MailTransports::DELIVERABLE, true)) {
                    throw new \RuntimeException('Request mail requires a delivery transport.');
                }
                Mail::mailer($mailer)->to($attempt->recipient)->send($mail);
                $attempt->update(['status' => 'submitted', 'submitted_at' => now()]);
            });
        } catch (\Throwable) {
            throw new \RuntimeException('Mentorship request email submission failed.');
        }
    }

    public function failed(?\Throwable $exception): void
    {
        MentorshipRequestMailAttempt::whereKey($this->attemptId)->where('status', 'queued')
            ->update(['status' => 'failed', 'failed_at' => now(), 'failure_stage' => 'submission']);
    }
}
