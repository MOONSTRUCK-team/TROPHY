<?php

namespace App\Services\Mentors;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Jobs\SendMentorMail;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class MentorMailDelivery
{
    public function activation(MentorInvitation $invitation, AdminActionLog $audit, #[\SensitiveParameter] string $token): MentorMailAttempt
    {
        return DB::transaction(function () use ($invitation, $audit, $token) {
            $current = MentorInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $event = AdminActionLog::whereKey($audit->id)->where('invitation_id', $current->id)
                ->whereIn('action', ['mentor_activation_issued', 'mentor_activation_regenerated', 'mentor_activation_resent'])->firstOrFail();
            $latestEventId = AdminActionLog::where('invitation_id', $current->id)
                ->whereIn('action', ['mentor_activation_issued', 'mentor_activation_regenerated', 'mentor_activation_resent'])->orderByDesc('id')->value('id');
            if (! ManageMentorInvitation::validActivationCredential($current, $token, $current->generation)
                || ! $current->target_user_id || ! $current->mentor_profile_id || $event->id !== $latestEventId
                || $event->target_user_id !== $current->target_user_id || $event->performed_by !== $event->actor_id
                || ($current->generation === 1 && ($event->action !== 'mentor_activation_issued' || $event->actor_id !== $current->authorizing_admin_id))
                || ($current->generation > 1 && ! in_array($event->action, ['mentor_activation_regenerated', 'mentor_activation_resent'], true))) {
                throw new \InvalidArgumentException('Unsupported activation mail event.');
            }
            $attempt = MentorMailAttempt::firstOrCreate([
                'event_key' => self::activationEventKey($current), 'recipient' => $current->email,
            ], [
                'user_id' => $current->target_user_id, 'mentor_profile_id' => $current->mentor_profile_id,
                'invitation_id' => $current->id, 'audit_id' => $event->id, 'event_type' => 'activation',
                'generation' => $current->generation, 'credential_version' => User::whereKey($current->target_user_id)->value('credential_version'),
                'status' => 'queued',
            ]);
            if ($attempt->wasRecentlyCreated) {
                $this->dispatchAfterCommit($attempt, $token);
            }

            return $attempt;
        });
    }

    public static function activationEventKey(MentorInvitation $invitation): string
    {
        return 'activation:'.$invitation->id.':'.$invitation->generation;
    }

    public function invitation(MentorInvitation $invitation, AdminActionLog $audit, #[\SensitiveParameter] string $token): MentorMailAttempt
    {
        return DB::transaction(function () use ($invitation, $audit, $token) {
            $current = MentorInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            $event = AdminActionLog::whereKey($audit->id)->where('invitation_id', $current->id)
                ->whereIn('action', ['mentor_invitation_issued', 'mentor_invitation_regenerated', 'mentor_invitation_resent'])->firstOrFail();
            $latestEventId = AdminActionLog::where('invitation_id', $current->id)
                ->whereIn('action', ['mentor_invitation_issued', 'mentor_invitation_regenerated', 'mentor_invitation_resent'])->orderByDesc('id')->value('id');
            if ($current->purpose !== 'invitation' || $current->accepted_at || $current->activated_at
                || $current->cancelled_at || $current->expires_at->lte(now())
                || $event->id !== $latestEventId
                || ($current->generation === 1 && ($event->action !== 'mentor_invitation_issued' || $event->actor_id !== $current->authorizing_admin_id))
                || ($current->generation > 1 && ! in_array($event->action, ['mentor_invitation_regenerated', 'mentor_invitation_resent'], true))
                || ! hash_equals($current->token_hash, hash('sha256', $token))) {
                throw new \InvalidArgumentException('Unsupported invitation mail event.');
            }
            $attempt = MentorMailAttempt::firstOrCreate([
                'event_key' => self::invitationEventKey($current), 'recipient' => $current->email,
            ], [
                'user_id' => $current->target_user_id, 'mentor_profile_id' => $current->mentor_profile_id,
                'invitation_id' => $current->id, 'audit_id' => $event->id, 'event_type' => 'invitation',
                'generation' => $current->generation, 'credential_version' => $current->target_user_id
                    ? User::whereKey($current->target_user_id)->value('credential_version') : null,
                'status' => 'queued',
            ]);
            if ($attempt->wasRecentlyCreated) {
                $this->dispatchAfterCommit($attempt, $token);
            }

            return $attempt;
        });
    }

    public static function invitationEventKey(MentorInvitation $invitation): string
    {
        return 'invitation:'.$invitation->id.':'.$invitation->generation;
    }

    public function outcome(MentorProfile $profile, AdminActionLog $decision): MentorMailAttempt
    {
        return DB::transaction(function () use ($profile, $decision) {
            $ownerId = MentorProfile::whereKey($profile->id)->value('user_id');
            $user = User::whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $current = MentorProfile::whereKey($profile->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $audit = AdminActionLog::whereKey($decision->id)->where('target_user_id', $user->id)->firstOrFail();
            $event = match ($audit->action) {
                'mentor_approved' => 'approval',
                'mentor_rejected' => 'rejection',
                'mentor_changes_requested' => 'changes_requested',
                default => throw new \InvalidArgumentException('Unsupported mentor outcome event.'),
            };
            abort_unless($audit->review_cycle !== null && $audit->review_cycle > 0 && $audit->reviewed_content_version !== null, 422);
            $attempt = MentorMailAttempt::firstOrCreate([
                'event_key' => 'decision:'.$audit->id, 'recipient' => strtolower($user->email),
            ], [
                'user_id' => $user->id, 'mentor_profile_id' => $current->id, 'audit_id' => $audit->id,
                'event_type' => $event, 'generation' => $audit->review_cycle, 'review_cycle' => $audit->review_cycle,
                'credential_version' => $user->credential_version, 'status' => 'queued',
            ]);
            if ($attempt->wasRecentlyCreated) {
                $this->dispatchAfterCommit($attempt);
            }

            return $attempt;
        });
    }

    /** The Save transaction already holds the owner and these recipient rows before the profile. */
    public function pending(MentorProfile $profile, Collection $lockedRecipients): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Pending review notifications require the profile Save transaction.');
        }
        if ($profile->approval_status !== MentorApprovalStatus::Pending || $profile->review_cycle < 1
            || $profile->joining_path !== MentorJoiningPath::SelfRegistration->value) {
            throw new \InvalidArgumentException('Unsupported pending review event.');
        }
        foreach ($lockedRecipients as $recipient) {
            if (! $recipient->isActive() || $recipient->role !== UserRole::Administrator) {
                continue;
            }
            $attempt = MentorMailAttempt::firstOrCreate([
                'event_key' => self::pendingEventKey($profile), 'recipient' => strtolower($recipient->email),
            ], [
                'user_id' => $recipient->id, 'mentor_profile_id' => $profile->id, 'event_type' => 'pending_review',
                'generation' => $profile->review_cycle, 'review_cycle' => $profile->review_cycle,
                'credential_version' => $recipient->credential_version, 'status' => 'queued',
            ]);
            if ($attempt->wasRecentlyCreated) {
                $this->dispatchAfterCommit($attempt);
            }
        }
    }

    public static function pendingEventKey(MentorProfile $profile): string
    {
        return 'pending:'.$profile->id.':'.$profile->review_cycle;
    }

    private function dispatchAfterCommit(MentorMailAttempt $attempt, #[\SensitiveParameter] ?string $invitationToken = null): void
    {
        DB::afterCommit(function () use ($attempt, $invitationToken) {
            try {
                SendMentorMail::dispatch($attempt->id, $invitationToken)->onConnection('database')->onQueue('account-mail');
            } catch (\Throwable) {
                MentorMailAttempt::whereKey($attempt->id)->where('status', 'queued')
                    ->update(['status' => 'failed', 'failed_at' => now()]);
            }
        });
    }
}
