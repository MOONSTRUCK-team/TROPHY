<?php

namespace App\Console\Commands;

use App\Mail\FoundationProbeMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendFoundationMail extends Command
{
    protected $signature = 'trophy:mail-probe {--recipient= : Authorized test recipient} {--authorized : Confirm recipient authorization} {--live : Use configured live SMTP instead of local capture}';

    protected $description = 'Queue one explicitly authorized email delivery check';

    public function handle(): int
    {
        $recipient = $this->option('recipient');
        if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ! $this->option('authorized')) {
            $this->error('Supply a valid --recipient and confirm --authorized.');

            return self::FAILURE;
        }
        $live = $this->option('live');
        if (! $live && (! app()->environment(['local', 'testing']) || ! str_ends_with(strtolower($recipient), '.test'))) {
            $this->error('Capture probes require local/testing and a reserved .test recipient.');

            return self::FAILURE;
        }
        if ($live && (! config('mail.mailers.smtp.require_tls') || ! config('mail.mailers.smtp.username') || ! config('mail.mailers.smtp.password'))) {
            $this->error('Live SMTP requires TLS and private provider credentials.');

            return self::FAILURE;
        }
        $mail = new FoundationProbeMail;
        if (! $live) {
            $mail->from('probe@trophy.test', 'TROPHY');
        }
        Mail::mailer($live ? 'smtp' : 'capture')->to($recipient)->queue($mail);
        $this->info('Probe queued on foundation-probes; run the database worker to deliver it.');

        return self::SUCCESS;
    }
}
