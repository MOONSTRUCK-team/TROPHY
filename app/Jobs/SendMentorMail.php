<?php

namespace App\Jobs;

use App\Enums\MentorApprovalStatus;
use App\Enums\UserRole;
use App\Mail\MentorReviewOutcomeMail;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendMentorMail implements ShouldBeEncrypted, ShouldQueue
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
            DB::transaction(function () {
                $snapshot = MentorMailAttempt::find($this->attemptId);
                if (! $snapshot) {
                    return;
                }
                // Match review/profile saves: owner, profile, then attempt. Keep locks through submission.
                $user = User::whereKey($snapshot->user_id)->lockForUpdate()->first();
                $profile = MentorProfile::whereKey($snapshot->mentor_profile_id)->lockForUpdate()->first();
                $attempt = MentorMailAttempt::whereKey($this->attemptId)->lockForUpdate()->first();
                if (! $attempt || $attempt->status !== 'queued') {
                    return;
                }
                $mail = match ($attempt->event_type) {
                    'approval' => $this->approvalMail($attempt, $user, $profile),
                    default => throw new \InvalidArgumentException('Unsupported mentor mail event.'),
                };
                if (! $mail) {
                    $attempt->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                    return;
                }
                $mailer = config('mail.default');
                if (! in_array(config("mail.mailers.$mailer.transport"), ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)) {
                    throw new \RuntimeException('Mentor mail requires a delivery transport.');
                }
                Mail::mailer($mailer)->to($attempt->recipient)->send($mail);
                $attempt->update(['status' => 'submitted', 'submitted_at' => now()]);
            });
        } catch (\Throwable) {
            // Provider exceptions may include credentials, addresses or message bodies. Never chain them.
            throw new \RuntimeException('Mentor email submission failed.');
        }
    }

    private function approvalMail(MentorMailAttempt $attempt, ?User $user, ?MentorProfile $profile): ?MentorReviewOutcomeMail
    {
        if (! $user || ! $profile || ! $user->isActive() || $user->role !== UserRole::Mentor
            || $profile->user_id !== $user->id || $attempt->recipient !== $user->email
            || $attempt->credential_version !== $user->credential_version
            || $profile->approval_status !== MentorApprovalStatus::Approved
            || $attempt->generation !== $profile->review_cycle || $attempt->review_cycle !== $profile->review_cycle) {
            return null;
        }
        $decision = AdminActionLog::whereKey($attempt->audit_id)->where('target_user_id', $user->id)
            ->where('action', 'mentor_approved')->where('review_cycle', $attempt->review_cycle)->first();
        $latestDecisionId = AdminActionLog::where('target_user_id', $user->id)
            ->whereIn('action', ['mentor_approved', 'mentor_rejected', 'mentor_changes_requested'])->orderByDesc('id')->value('id');
        if (! $decision || $latestDecisionId !== $decision->id || $attempt->event_key !== 'decision:'.$decision->id) {
            return null;
        }

        return new MentorReviewOutcomeMail($profile->full_name, 'approved', route('account.mentor'));
    }

    public function failed(?\Throwable $exception): void
    {
        MentorMailAttempt::whereKey($this->attemptId)->where('status', 'queued')->update(['status' => 'failed', 'failed_at' => now()]);
    }
}
