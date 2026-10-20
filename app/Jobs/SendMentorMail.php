<?php

namespace App\Jobs;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Mail\MentorPendingReviewMail;
use App\Mail\MentorReviewOutcomeMail;
use App\Models\AdminActionLog;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\MentorMailDelivery;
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
                $ownerId = MentorProfile::whereKey($snapshot->mentor_profile_id)->value('user_id');
                // Pending mail has two users: recipient administrator and owning mentor. Like Save
                // and review actions, lock them in ascending ID order before profile and attempt.
                $users = User::whereIn('id', array_filter([$snapshot->user_id, $ownerId]))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $user = $users->get($snapshot->user_id);
                $owner = $users->get($ownerId);
                $profile = MentorProfile::whereKey($snapshot->mentor_profile_id)->lockForUpdate()->first();
                $attempt = MentorMailAttempt::whereKey($this->attemptId)->lockForUpdate()->first();
                if (! $attempt || $attempt->status !== 'queued') {
                    return;
                }
                if ($attempt->user_id !== $snapshot->user_id || $attempt->mentor_profile_id !== $snapshot->mentor_profile_id
                    || ! $profile || $profile->user_id !== $ownerId) {
                    $attempt->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                    return;
                }
                $mail = match ($attempt->event_type) {
                    'approval' => $this->outcomeMail($attempt, $user, $profile, MentorApprovalStatus::Approved, 'mentor_approved', 'approved'),
                    'rejection' => $this->outcomeMail($attempt, $user, $profile, MentorApprovalStatus::Rejected, 'mentor_rejected', 'rejected'),
                    'changes_requested' => $this->outcomeMail($attempt, $user, $profile, MentorApprovalStatus::ChangesRequested, 'mentor_changes_requested', 'changes_requested'),
                    'pending_review' => $this->pendingMail($attempt, $user, $owner, $profile),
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

    private function outcomeMail(MentorMailAttempt $attempt, ?User $user, ?MentorProfile $profile, MentorApprovalStatus $status, string $action, string $outcome): ?MentorReviewOutcomeMail
    {
        if (! $user || ! $profile || ! $user->isActive() || $user->role !== UserRole::Mentor
            || ! $user->hasVerifiedEmail() || $profile->user_id !== $user->id || $attempt->recipient !== $user->email
            || $attempt->credential_version !== $user->credential_version
            || $profile->approval_status !== $status
            || $attempt->generation !== $profile->review_cycle || $attempt->review_cycle !== $profile->review_cycle) {
            return null;
        }
        $decision = AdminActionLog::whereKey($attempt->audit_id)->where('target_user_id', $user->id)
            ->where('action', $action)->where('review_cycle', $attempt->review_cycle)->first();
        $latestDecisionId = AdminActionLog::where('target_user_id', $user->id)
            ->whereIn('action', ['mentor_approved', 'mentor_rejected', 'mentor_changes_requested'])->orderByDesc('id')->value('id');
        if (! $decision || $latestDecisionId !== $decision->id || $attempt->event_key !== 'decision:'.$decision->id
            || ! $decision->reviewed_content_version || $decision->reviewed_content_version > $profile->content_version) {
            return null;
        }

        return new MentorReviewOutcomeMail($profile->full_name ?: 'Mentor', $outcome, route('account.mentor'), $decision->mentor_message);
    }

    private function pendingMail(MentorMailAttempt $attempt, ?User $recipient, ?User $owner, ?MentorProfile $profile): ?MentorPendingReviewMail
    {
        if (! $recipient?->isAdministrator() || ! $owner?->isActive() || $owner->role !== UserRole::Mentor
            || ! $owner->hasVerifiedEmail() || ! $profile || $profile->user_id !== $owner->id
            || $attempt->recipient !== $recipient->email || $attempt->credential_version !== $recipient->credential_version
            || $profile->joining_path !== MentorJoiningPath::SelfRegistration->value
            || $profile->approval_status !== MentorApprovalStatus::Pending || $attempt->audit_id !== null
            || $attempt->review_cycle !== $profile->review_cycle || $attempt->generation !== $profile->review_cycle
            || $attempt->event_key !== MentorMailDelivery::pendingEventKey($profile)) {
            return null;
        }

        return new MentorPendingReviewMail($profile->full_name ?: 'Unnamed mentor profile', url('/admin/mentor-reviews'));
    }

    public function failed(?\Throwable $exception): void
    {
        MentorMailAttempt::whereKey($this->attemptId)->where('status', 'queued')->update(['status' => 'failed', 'failed_at' => now()]);
    }
}
