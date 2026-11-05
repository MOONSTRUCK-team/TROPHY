<?php

namespace App\Services\Mentors;

use App\Enums\MentorApprovalStatus;
use App\Enums\MentorJoiningPath;
use App\Enums\UserRole;
use App\Http\Requests\SetMentorConsentRequest;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SetMentorConsent
{
    public function execute(User $actor, array $data, int $credentialVersion): MentorProfile
    {
        $profile = DB::transaction(function () use ($actor, $data, $credentialVersion) {
            $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive() && $user->role === UserRole::Mentor && $credentialVersion === $user->credential_version, 403);
            $profile = $user->mentorProfile()->lockForUpdate()->firstOrFail();
            $validated = Validator::make($data, SetMentorConsentRequest::consentRules($data))->validate();
            if (! $validated['consent']) {
                // Withdrawal wins even from an old page or with invalid unsaved inputs.
                if ($profile->consent_withdrawn_at === null) {
                    $profile->consent_withdrawn_at = now();
                    $profile->consent_version++;
                    $profile->save();
                }

                return $profile;
            }
            if ((int) $validated['content_version'] !== $profile->content_version
                || (int) $validated['consent_version'] !== $profile->consent_version) {
                throw ValidationException::withMessages(['consent' => 'Your profile or consent changed. Reload your profile before giving consent.']);
            }
            $profile->public_consent_at = now();
            $profile->consent_withdrawn_at = null;
            $profile->consent_text_version = MentorProfileCompleteness::CONSENT_TEXT_VERSION;
            $profile->consent_version++;
            $profile->save();

            // Publication still requires every approval and visibility gate.
            return $profile;
        });
        if ($data['consent'] && $profile->joining_path === MentorJoiningPath::SelfRegistration->value
            && in_array($profile->approval_status, [MentorApprovalStatus::Draft, MentorApprovalStatus::ChangesRequested], true)) {
            return app(SaveMentorProfile::class)->execute($actor, [], $credentialVersion);
        }

        return $profile;
    }
}
