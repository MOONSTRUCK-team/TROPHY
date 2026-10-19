<?php

namespace App\Services\Mentors;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\AdminActionLog;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReviewMentorProfile
{
    public const STALE_MESSAGE = 'This profile changed after you opened it. Reload the profile and review the latest information before deciding.';

    public function __construct(private MentorProfileCompleteness $completeness, private MentorMailDelivery $mail) {}

    public function approve(User $actor, MentorProfile $profile, int $expectedVersion, int $credentialVersion, ?string $note = null): MentorProfile
    {
        return DB::transaction(function () use ($actor, $profile, $expectedVersion, $credentialVersion, $note) {
            [$admin, $current] = $this->lockProfile($actor, $profile->id, $credentialVersion);
            if ($current->approval_status !== MentorApprovalStatus::Pending || $current->content_version !== $expectedVersion) {
                throw ValidationException::withMessages(['profile' => self::STALE_MESSAGE]);
            }
            Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:1000']])->validate();
            if (! $current->user->isActive() || $current->user->role !== UserRole::Mentor
                || ! $current->user->hasVerifiedEmail() || $current->joining_path !== MentorJoiningPath::SelfRegistration->value
                || ! $current->public_consent_at || $current->consent_withdrawn_at
                || $current->consent_text_version !== MentorProfileCompleteness::CONSENT_TEXT_VERSION
                || $current->hidden_at || ! $this->completeness->isComplete($current)) {
                throw ValidationException::withMessages(['profile' => 'Approval requires a complete pending profile, confirmed email, current public-display consent and an active mentor account without an administrator restriction.']);
            }

            $current->forceFill(['approval_status' => MentorApprovalStatus::Approved, 'approved_by' => $admin->id, 'approved_at' => now()])->save();
            $decision = AdminActionLog::create([
                'actor_id' => $admin->id, 'performed_by' => $admin->id, 'target_user_id' => $current->user_id,
                'action' => 'mentor_approved', 'reviewed_content_version' => $current->content_version,
                'review_cycle' => $current->review_cycle, 'note' => $note, 'created_at' => now(),
            ]);
            // The status, immutable event and owned attempt commit as a unit. Dispatch happens afterward.
            $this->mail->outcome($current, $decision);

            return $current;
        });
    }

    public function snapshot(User $actor, int $profileId, int $credentialVersion): array
    {
        return DB::transaction(function () use ($actor, $profileId, $credentialVersion) {
            [, $profile] = $this->lockProfile($actor, $profileId, $credentialVersion);
            $fields = [];
            foreach ($this->completeness->fields() as $key => [$label]) {
                if (isset(MentorProfileCompleteness::TAXONOMIES[$key])) {
                    $relation = MentorProfileCompleteness::TAXONOMIES[$key];
                    $value = $profile->$relation->map(fn ($choice) => $choice->name.($choice->active ? '' : ' — Unavailable'))->all();
                } else {
                    $value = $key === 'availability' ? $profile->availability->label() : $profile->$key;
                }
                $fields[$key] = ['label' => $label, 'value' => $value];
            }

            return [
                'id' => $profile->id, 'content_version' => $profile->content_version,
                'fields' => $fields, 'status' => $profile->approval_status->value,
                'updated_at' => $profile->updated_at->toIso8601String(),
                'review_cycle' => $profile->review_cycle, 'missing' => $this->completeness->missingFields($profile),
                'consent' => $profile->public_consent_at !== null && $profile->consent_withdrawn_at === null
                    && $profile->consent_text_version === MentorProfileCompleteness::CONSENT_TEXT_VERSION,
                'hidden' => $profile->hidden_at !== null, 'hide_reason' => $profile->hide_reason,
                'history' => AdminActionLog::where('target_user_id', $profile->user_id)->where('action', 'like', 'mentor_%')
                    ->orderByDesc('id')->get()->map(fn ($entry) => [
                        'action' => $entry->action, 'actor_id' => $entry->actor_id,
                        'performed_by' => $entry->performed_by, 'created_at' => $entry->created_at->toIso8601String(),
                        'reviewed_content_version' => $entry->reviewed_content_version,
                        'note' => $entry->note, 'mentor_message' => $entry->mentor_message,
                    ])->all(),
            ];
        });
    }

    private function lockProfile(User $actor, int $profileId, int $credentialVersion): array
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $ownerId = MentorProfile::whereKey($profileId)->value('user_id');
        abort_unless($ownerId, 404);
        // All operations that need multiple users acquire them in ascending ID order.
        $users = User::whereIn('id', [$actor->id, $ownerId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $admin = $users->get($actor->id);
        abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
        $profile = MentorProfile::whereKey($profileId)->where('user_id', $ownerId)->lockForUpdate()->firstOrFail();
        $profile->setRelation('user', $users->get($ownerId));
        foreach (MentorProfileCompleteness::TAXONOMIES as $relation) {
            // Prevent category deactivation between completeness validation and the decision.
            $profile->setRelation($relation, $profile->$relation()->sharedLock()->get());
        }

        return [$admin, $profile];
    }
}
