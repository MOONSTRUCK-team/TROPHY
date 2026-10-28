<?php

namespace App\Jobs;

use App\Mail\AccountPasswordResetMail;
use App\Mail\AccountVerificationMail;
use App\Models\AccountMailAttempt;
use App\Models\User;
use App\Support\MailTransports;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

class SendAccountMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [10, 30];

    public function __construct(public string $attemptId, public string $url, public ?string $token = null)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        try {
            DB::transaction(function () {
                // Lock order matches credential changes: user first, then attempt.
                $snapshot = AccountMailAttempt::find($this->attemptId);
                if (! $snapshot) {
                    return;
                }
                $user = User::whereKey($snapshot->user_id)->lockForUpdate()->first();
                $attempt = AccountMailAttempt::whereKey($this->attemptId)->lockForUpdate()->first();
                if (! $attempt || $attempt->status !== 'queued') {
                    return;
                }
                if (! $user || ! $user->isActive() || $user->email !== $attempt->recipient || $user->credential_version !== (int) $attempt->credential_version || ($attempt->kind === 'verification' && ($user->hasVerifiedEmail() || ! $this->validVerificationUrl())) || ($attempt->kind === 'recovery' && ! Password::broker('users')->tokenExists($user, (string) $this->token))) {
                    $attempt->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                    return;
                }
                $mailer = config('mail.default');
                if (! in_array(config("mail.mailers.$mailer.transport"), MailTransports::DELIVERABLE, true)) {
                    throw new \RuntimeException('Credential mail requires a delivery transport.');
                }
                Mail::mailer($mailer)->to($attempt->recipient)->send($attempt->kind === 'recovery' ? new AccountPasswordResetMail($this->url) : new AccountVerificationMail($this->url));
                $attempt->update(['status' => 'submitted', 'submitted_at' => now()]);
            });
        } catch (\Throwable) {
            // Provider exceptions can contain credentials or the complete message.
            throw new \RuntimeException('Account email submission failed.');
        }
    }

    private function validVerificationUrl(): bool
    {
        parse_str((string) parse_url($this->url, PHP_URL_QUERY), $query);

        return isset($query['expires']) && (int) $query['expires'] > now()->timestamp;
    }

    public function failed(?\Throwable $exception): void
    {
        AccountMailAttempt::whereKey($this->attemptId)->where('status', 'queued')->update(['status' => 'failed', 'failed_at' => now()]);
    }
}
