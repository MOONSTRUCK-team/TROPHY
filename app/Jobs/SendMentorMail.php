<?php

namespace App\Jobs;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Mail\MentorActivationMail;
use App\Mail\MentorInvitationMail;
use App\Mail\MentorPendingReviewMail;
use App\Mail\MentorReviewOutcomeMail;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Mentors\ManageMentorInvitation;
use App\Services\Mentors\MentorMailDelivery;
use App\Support\MailTransports;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendMentorMail implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public array $backoff = [10, 30];

    public function __construct(public string $attemptId, #[\SensitiveParameter] public ?string $invitationToken = null)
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
                if ($snapshot->event_type === 'invitation') {
                    $this->sendInvitation($snapshot);

                    return;
                }
                if ($snapshot->event_type === 'activation') {
                    $this->sendActivation($snapshot);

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
                $this->submit($attempt, $mail);
            });
        } catch (\Throwable) {
            // Provider exceptions may include credentials, addresses or message bodies. Never chain them.
            throw new \RuntimeException('Mentor email submission failed.');
        }
    }

    private function sendInvitation(MentorMailAttempt $snapshot): void
    {
        $identity = MentorInvitation::find($snapshot->invitation_id);
        // Recipient can be absent at issue time. Re-query the fixed email at delivery time and
        // acquire any users before profile/invitation/attempt, matching the lifecycle lock order.
        $users = User::where(fn ($query) => $query->where('email', $identity?->email ?? $snapshot->recipient)
            ->orWhere('id', $identity?->target_user_id ?? $snapshot->user_id))
            ->orderBy('id')->lockForUpdate()->get();
        $recipient = $users->firstWhere('email', $identity?->email ?? $snapshot->recipient);
        $profile = $recipient ? MentorProfile::where('user_id', $recipient->id)->lockForUpdate()->first() : null;
        $invitation = MentorInvitation::whereKey($snapshot->invitation_id)->lockForUpdate()->first();
        $attempt = MentorMailAttempt::whereKey($this->attemptId)->lockForUpdate()->first();
        if (! $attempt || $attempt->status !== 'queued') {
            return;
        }
        $audit = $invitation ? AdminActionLog::whereKey($attempt->audit_id)->where('invitation_id', $invitation->id)
            ->whereIn('action', ['mentor_invitation_issued', 'mentor_invitation_regenerated', 'mentor_invitation_resent'])->first() : null;
        $latestEventId = $invitation ? AdminActionLog::where('invitation_id', $invitation->id)
            ->whereIn('action', ['mentor_invitation_issued', 'mentor_invitation_regenerated', 'mentor_invitation_resent'])->orderByDesc('id')->value('id') : null;
        if (! $invitation || ! $audit || $attempt->invitation_id !== $snapshot->invitation_id
            || $audit->id !== $latestEventId
            || ($invitation->generation === 1 && ($audit->action !== 'mentor_invitation_issued' || $audit->actor_id !== $invitation->authorizing_admin_id))
            || ($invitation->generation > 1 && ! in_array($audit->action, ['mentor_invitation_regenerated', 'mentor_invitation_resent'], true))
            || $attempt->event_type !== 'invitation' || $invitation->purpose !== 'invitation'
            || $attempt->recipient !== $invitation->email || $attempt->event_key !== MentorMailDelivery::invitationEventKey($invitation)
            || $attempt->generation !== $invitation->generation || $attempt->review_cycle !== null
            || $attempt->user_id !== $invitation->target_user_id || $attempt->mentor_profile_id !== $invitation->mentor_profile_id
            || $invitation->accepted_at || $invitation->activated_at || $invitation->cancelled_at || $invitation->expires_at->lte(now())
            || ! is_string($this->invitationToken) || ! preg_match('/\A[a-f0-9]{64}\z/', $this->invitationToken)
            || ! hash_equals($invitation->token_hash, hash('sha256', $this->invitationToken))
            || ($invitation->target_user_id !== null && ($recipient?->id !== $invitation->target_user_id
                || $attempt->credential_version !== $recipient?->credential_version))
            || ($invitation->target_user_id === null && $attempt->credential_version !== null)
            || ($invitation->mentor_profile_id !== null && $profile?->id !== $invitation->mentor_profile_id)
            || ($recipient && (! $recipient->isActive() || $recipient->role !== UserRole::Mentor
                || $profile?->approval_status === MentorApprovalStatus::Rejected))) {
            $attempt->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return;
        }
        $url = route('mentor-invitations.show', [
            'id' => $invitation->id, 'generation' => $invitation->generation, 'token' => $this->invitationToken,
        ]);
        $this->submit($attempt, new MentorInvitationMail($invitation->full_name, $invitation->email, $url,
            $invitation->expires_at->toDateTimeString().' '.$invitation->expires_at->timezoneName));
    }

    private function sendActivation(MentorMailAttempt $snapshot): void
    {
        $identity = MentorInvitation::find($snapshot->invitation_id);
        $users = User::where(fn ($query) => $query->where('email', $identity?->email ?? $snapshot->recipient)
            ->orWhere('id', $identity?->target_user_id ?? $snapshot->user_id))->orderBy('id')->lockForUpdate()->get();
        $recipient = $users->firstWhere('email', $identity?->email ?? $snapshot->recipient);
        $profile = $recipient ? MentorProfile::where('user_id', $recipient->id)->lockForUpdate()->first() : null;
        $invitation = MentorInvitation::whereKey($snapshot->invitation_id)->lockForUpdate()->first();
        $attempt = MentorMailAttempt::whereKey($this->attemptId)->lockForUpdate()->first();
        if (! $attempt || $attempt->status !== 'queued') {
            return;
        }
        $audit = $invitation ? AdminActionLog::whereKey($attempt->audit_id)->where('invitation_id', $invitation->id)
            ->whereIn('action', ['mentor_activation_issued', 'mentor_activation_regenerated', 'mentor_activation_resent'])->first() : null;
        $latestEventId = $invitation ? AdminActionLog::where('invitation_id', $invitation->id)
            ->whereIn('action', ['mentor_activation_issued', 'mentor_activation_regenerated', 'mentor_activation_resent'])->orderByDesc('id')->value('id') : null;
        if (! ManageMentorInvitation::validActivationCredential($invitation, $this->invitationToken, $attempt->generation)
            || ! $audit || $audit->id !== $latestEventId || $audit->target_user_id !== $invitation->target_user_id
            || $audit->performed_by !== $audit->actor_id
            || ($invitation->generation === 1 && ($audit->action !== 'mentor_activation_issued' || $audit->actor_id !== $invitation->authorizing_admin_id))
            || ($invitation->generation > 1 && ! in_array($audit->action, ['mentor_activation_regenerated', 'mentor_activation_resent'], true))
            || $attempt->invitation_id !== $snapshot->invitation_id || $attempt->event_type !== 'activation'
            || $attempt->recipient !== $invitation->email || $attempt->event_key !== MentorMailDelivery::activationEventKey($invitation)
            || $attempt->review_cycle !== null || ! $recipient || $recipient->id !== $invitation->target_user_id
            || $recipient->role !== UserRole::Mentor || $recipient->status !== AccountStatus::Invited
            || $attempt->user_id !== $recipient->id || $attempt->credential_version !== $recipient->credential_version
            || ! $profile || $profile->id !== $invitation->mentor_profile_id || $attempt->mentor_profile_id !== $profile->id
            || $profile->joining_path !== MentorJoiningPath::AdminCreated->value
            || $profile->authorizing_admin_id !== $invitation->authorizing_admin_id || $profile->approval_status !== MentorApprovalStatus::Draft) {
            $attempt->update(['status' => 'cancelled', 'cancelled_at' => now()]);

            return;
        }
        $url = route('mentor-activations.show', [
            'id' => $invitation->id, 'generation' => $invitation->generation, 'token' => $this->invitationToken,
        ]);
        $this->submit($attempt, new MentorActivationMail($invitation->full_name, $invitation->email, $url,
            $invitation->expires_at->toDateTimeString().' '.$invitation->expires_at->timezoneName));
    }

    private function submit(MentorMailAttempt $attempt, Mailable $mail): void
    {
        $mailer = config('mail.default');
        if (! in_array(config("mail.mailers.$mailer.transport"), MailTransports::DELIVERABLE, true)) {
            throw new \RuntimeException('Mentor mail requires a delivery transport.');
        }
        Mail::mailer($mailer)->to($attempt->recipient)->send($mail);
        $attempt->update(['status' => 'submitted', 'submitted_at' => now()]);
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
