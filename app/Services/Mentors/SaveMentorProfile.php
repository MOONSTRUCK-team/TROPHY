<?php

namespace App\Services\Mentors;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Models\MentorProfile;
use App\Models\User;
use App\Services\Accounts\EmailVerificationPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveMentorProfile
{
    public function __construct(private MentorProfileCompleteness $completeness) {}

    public function execute(User $actor, array $data, int $credentialVersion): MentorProfile
    {
        return DB::transaction(function () use ($actor, $data, $credentialVersion) {
            $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive() && $user->role === UserRole::Mentor && $credentialVersion === $user->credential_version, 403);
            $profile = $user->mentorProfile()->lockForUpdate()->firstOrFail();
            $validated = Validator::make($this->completeness->normalize($data), $this->completeness->rules())->validate();
            $membershipChanged = false;
            foreach (MentorProfileCompleteness::TAXONOMIES as $field => $relation) {
                if (! array_key_exists($field, $validated)) {
                    continue;
                }
                $ids = array_values(array_unique(array_map('intval', $validated[$field])));
                sort($ids);
                $existing = $profile->$relation()->pluck($field.'.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
                // Shared row locks keep active-ID validation valid through the pivot write.
                $choices = DB::table($field)->whereIn('id', $ids)->orderBy('id')->sharedLock()->get()->keyBy('id');
                foreach ($ids as $index => $id) {
                    if (! isset($choices[$id]) || (! $choices[$id]->active && ! in_array($id, $existing, true))) {
                        throw ValidationException::withMessages([$field.'.'.$index => 'Choose an active category. Unavailable saved choices may be removed.']);
                    }
                }
                $membershipChanged = $membershipChanged || $ids !== $existing;
                $profile->$relation()->sync($ids);
                unset($validated[$field]);
            }
            $consent = $validated['public_display_consent'] ?? false;
            $consentVersion = (int) ($validated['consent_version'] ?? $profile->consent_version);
            unset($validated['public_display_consent'], $validated['consent_version']);
            $profile->fill($validated);
            // Save records an explicit initial grant only. Withdrawal/restoration has its own command.
            if ($consent && $profile->public_consent_at === null && $profile->consent_withdrawn_at === null) {
                if ($consentVersion !== $profile->consent_version) {
                    throw ValidationException::withMessages(['public_display_consent' => 'Your consent changed. Reload your profile before saving again.']);
                }
                $profile->public_consent_at = now();
                $profile->consent_text_version = MentorProfileCompleteness::CONSENT_TEXT_VERSION;
                $profile->consent_version++;
            }
            if ($profile->isDirty() || $membershipChanged) {
                $profile->content_version++;
            }
            $profile->completed_at = $this->completeness->isComplete($profile) ? ($profile->completed_at ?? now()) : null;
            if ($profile->completed_at && app(EmailVerificationPolicy::class)->allowsMentorSubmission($user)
                && $profile->public_consent_at && ! $profile->consent_withdrawn_at && ! $profile->hidden_at
                && $profile->joining_path === MentorJoiningPath::SelfRegistration->value
                && in_array($profile->approval_status, [MentorApprovalStatus::Draft, MentorApprovalStatus::ChangesRequested], true)) {
                $profile->approval_status = MentorApprovalStatus::Pending;
                $profile->review_cycle++;
                $profile->submitted_at = now();
            }
            $profile->save();
            $user->name = $profile->full_name ?? '';
            $user->save();

            return $profile;
        });
    }
}
