<?php

namespace App\Services\Mentors;

use App\Enums\AccountStatus;
use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\AdminActionLog;
use App\Models\MentorInvitation;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Accounts\EmailVerificationPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveMentorProfile
{
    public function __construct(private MentorProfileCompleteness $completeness, private MentorMailDelivery $mail) {}

    public function execute(User $actor, array $data, int $credentialVersion): MentorProfile
    {
        return DB::transaction(function () use ($actor, $data, $credentialVersion) {
            $authorizerId = MentorProfile::where('user_id', $actor->id)->value('authorizing_admin_id');
            // Lock all potential recipients with the owner, in ID order, before the profile.
            // Never discover/lock administrators later while already holding the profile lock.
            $users = User::where(fn ($query) => $query->whereKey($actor->id)->orWhere('id', $authorizerId)
                ->orWhere(fn ($admins) => $admins->where('role', UserRole::Administrator->value)->where('status', AccountStatus::Active->value)))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $user = $users->get($actor->id);
            abort_unless($user, 404);
            abort_unless($user->isActive() && $user->role === UserRole::Mentor && $credentialVersion === $user->credential_version, 403);
            $profile = $user->mentorProfile()->lockForUpdate()->firstOrFail();
            if ($profile->joining_path === MentorJoiningPath::AdminCreated->value) {
                abort_unless(Auth::id() === $user->id, 403);
            }
            $normalized = $this->completeness->normalize($data);
            $validator = Validator::make($normalized, $this->completeness->rules() + ['content_version' => ['sometimes', 'integer', 'min:1']]);
            $errors = $validator->errors()->messages();
            foreach (['content_version', 'consent_version'] as $version) {
                if (array_key_exists($version, $normalized) && ! isset($errors[$version])
                    && (int) $normalized[$version] !== $profile->$version) {
                    throw ValidationException::withMessages(['profile' => 'Your profile changed since this page opened. Reload your profile before saving again. Your changes were not saved.']);
                }
            }
            if ($profile->approval_status === MentorApprovalStatus::Approved) {
                $candidate = array_replace($profile->getAttributes(), array_intersect_key($normalized, array_flip($profile->getFillable())));
                $errors = array_replace($errors, Validator::make($candidate, $this->completeness->rules(true))->errors()->messages());
            }
            $membershipChanged = false;
            $memberships = [];
            foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
                // Invalid supplied membership cannot be used even as a candidate query.
                if (array_filter(array_keys($errors), fn ($key) => $key === $field || str_starts_with($key, $field.'.'))) {
                    continue;
                }
                $existing = $profile->$relation()->pluck($field.'.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $ids = array_key_exists($field, $normalized)
                    ? array_values(array_unique(array_map('intval', $normalized[$field]))) : $existing;
                sort($ids);
                // Shared row locks keep active-ID validation valid through the pivot write.
                $choices = DB::table($field)->whereIn('id', $ids)->orderBy('id')->sharedLock()->get()->keyBy('id');
                foreach ($ids as $index => $id) {
                    if (! isset($choices[$id]) || (! $choices[$id]->active && ! in_array($id, $existing, true))) {
                        $errors[$field.'.'.$index] = ['Choose an active category. Unavailable saved choices may be removed.'];
                    }
                }
                if ($profile->approval_status === MentorApprovalStatus::Approved && ! $choices->contains(fn ($choice) => $choice->active)) {
                    $errors[$field] = ['Select at least one active '.$this->completeness->fields()[$field][0].' category.'];
                }
                if (array_key_exists($field, $normalized)) {
                    $membershipChanged = $membershipChanged || $ids !== $existing;
                    $memberships[$relation] = $ids;
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $validated = $validator->validated();
            foreach (array_keys(MentorProfileCompleteness::TAXONOMIES) as $field) {
                unset($validated[$field]);
            }
            $consent = $validated['public_display_consent'] ?? false;
            $checked = $validated['mentor_checked'] ?? false;
            $consentVersion = (int) ($validated['consent_version'] ?? $profile->consent_version);
            unset($validated['public_display_consent'], $validated['consent_version'], $validated['content_version'], $validated['mentor_checked']);
            $profile->fill($validated);
            if ($profile->joining_path === MentorJoiningPath::AdminCreated->value && $checked) {
                // A normal Save is progress only; the mentor explicitly acknowledges the data.
                $profile->mentor_checked_at ??= now();
            }
            // Save records an explicit initial grant only. Withdrawal/restoration has its own command.
            if ($consent && $profile->public_consent_at === null && $profile->consent_withdrawn_at === null) {
                if ($consentVersion !== $profile->consent_version) {
                    throw ValidationException::withMessages(['public_display_consent' => 'Your consent changed. Reload your profile before saving again.']);
                }
                $profile->public_consent_at = now();
                $profile->consent_text_version = MentorProfileCompleteness::CONSENT_TEXT_VERSION;
                $profile->consent_version++;
            }
            foreach ($memberships as $relation => $ids) {
                $profile->$relation()->sync($ids);
            }
            if ($profile->isDirty() || $membershipChanged) {
                $profile->content_version++;
            }
            $profile->completed_at = $this->completeness->isComplete($profile) ? ($profile->completed_at ?? now()) : null;
            $enteredPending = false;
            if ($profile->completed_at && app(EmailVerificationPolicy::class)->allowsMentorSubmission($user)
                && $profile->public_consent_at && ! $profile->consent_withdrawn_at && ! $profile->hidden_at
                && $profile->joining_path === MentorJoiningPath::SelfRegistration->value
                && in_array($profile->approval_status, [MentorApprovalStatus::Draft, MentorApprovalStatus::ChangesRequested], true)) {
                $profile->approval_status = MentorApprovalStatus::Pending;
                $profile->review_cycle++;
                $profile->submitted_at = now();
                $profile->review_message = null;
                // A no-content-change resubmission must still invalidate earlier review snapshots.
                if (! $profile->isDirty('content_version')) {
                    $profile->content_version++;
                }
                $enteredPending = true;
            }
            if (in_array($profile->joining_path, [MentorJoiningPath::Invitation->value, MentorJoiningPath::AdminCreated->value], true)) {
                // The mentor's own Save checks the current data. The original invitation
                // authorization persists across logins; it never reopens a rejected profile.
                $activation = $profile->joining_path === MentorJoiningPath::AdminCreated->value;
                if (! $activation) {
                    $profile->mentor_checked_at = now();
                }
                $invitation = MentorInvitation::where('mentor_profile_id', $profile->id)
                    ->where('target_user_id', $user->id)
                    ->where('purpose', $activation ? 'activation' : 'invitation')->where('authorizing_admin_id', $profile->authorizing_admin_id)
                    ->whereNotNull($activation ? 'activated_at' : 'accepted_at')->whereNull('cancelled_at')->orderByDesc('id')->lockForUpdate()->first();
                // Consumed authorization binds the individual and profile permanently.
                // Its historical recipient email need not equal a later identity-checked,
                // reverified login correction. Unused redemption keeps its fixed-email gate.
                $issuance = $invitation ? AdminActionLog::where('invitation_id', $invitation->id)
                    ->where('action', $activation ? 'mentor_activation_issued' : 'mentor_invitation_issued')
                    ->where('actor_id', $invitation->authorizing_admin_id)->where('performed_by', $invitation->authorizing_admin_id)
                    ->where(fn ($query) => $activation ? $query->where('target_user_id', $user->id)
                        : $query->whereNull('target_user_id')->orWhere('target_user_id', $user->id))
                    ->first() : null;
                $consumed = $issuance ? AdminActionLog::where('invitation_id', $invitation->id)
                    ->where('action', $activation ? 'mentor_activation_completed' : 'mentor_invitation_accepted')
                    ->where('actor_id', $invitation->authorizing_admin_id)->where('performed_by', $user->id)
                    ->where('target_user_id', $user->id)->where('issuance_id', $issuance->id)
                    ->where('id', '>', $issuance->id)->first() : null;
                if ($invitation && $consumed && $profile->mentor_checked_at && $profile->completed_at && $user->hasVerifiedEmail()
                    && $profile->public_consent_at && ! $profile->consent_withdrawn_at
                    && $profile->consent_text_version === MentorProfileCompleteness::CONSENT_TEXT_VERSION && ! $profile->hidden_at
                    && in_array($profile->approval_status, [MentorApprovalStatus::Draft, MentorApprovalStatus::Pending, MentorApprovalStatus::ChangesRequested], true)) {
                    $profile->approval_status = MentorApprovalStatus::Approved;
                    $profile->approved_by = $invitation->authorizing_admin_id;
                    $profile->approved_at = now();
                    $profile->review_message = null;
                    AdminActionLog::create([
                        'actor_id' => $invitation->authorizing_admin_id, 'performed_by' => $user->id,
                        'target_user_id' => $user->id, 'invitation_id' => $invitation->id,
                        'action' => $activation ? 'mentor_activation_approved' : 'mentor_invitation_approved', 'reviewed_content_version' => $profile->content_version,
                        'review_cycle' => $profile->review_cycle, 'created_at' => now(),
                        'issuance_id' => $issuance->id,
                    ]);
                }
            }
            $profile->save();
            $user->name = $profile->full_name ?? '';
            $user->save();
            if ($enteredPending) {
                $this->mail->pending($profile, $users->filter(fn (User $recipient) => $recipient->isAdministrator()));
            }

            return $profile;
        });
    }
}
