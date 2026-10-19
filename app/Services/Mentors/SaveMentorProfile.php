<?php

namespace App\Services\Mentors;

use App\Enums\UserRole;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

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
            $profile->fill($validated);
            if ($profile->isDirty()) {
                $profile->content_version++;
            }
            $profile->completed_at = $this->completeness->isComplete($profile) ? ($profile->completed_at ?? now()) : null;
            $profile->save();
            $user->name = $profile->full_name ?? '';
            $user->save();

            return $profile;
        });
    }
}
