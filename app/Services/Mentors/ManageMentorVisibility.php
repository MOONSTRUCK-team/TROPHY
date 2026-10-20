<?php

namespace App\Services\Mentors;

use App\Enums\UserRole;
use App\Models\AdminActionLog;
use App\Models\MentorProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageMentorVisibility
{
    public function hide(User $actor, MentorProfile $profile, int $expectedVersion, int $credentialVersion, string $message, ?string $note = null): MentorProfile
    {
        return $this->change($actor, $profile, $expectedVersion, $credentialVersion, true, $message, $note);
    }

    public function show(User $actor, MentorProfile $profile, int $expectedVersion, int $credentialVersion, ?string $note = null): MentorProfile
    {
        return $this->change($actor, $profile, $expectedVersion, $credentialVersion, false, null, $note);
    }

    private function change(User $actor, MentorProfile $profile, int $expectedVersion, int $credentialVersion, bool $hidden, ?string $message, ?string $note): MentorProfile
    {
        return DB::transaction(function () use ($actor, $profile, $expectedVersion, $credentialVersion, $hidden, $message, $note) {
            abort_unless(Auth::id() === $actor->id, 403);
            $ownerId = MentorProfile::whereKey($profile->id)->value('user_id');
            abort_unless($ownerId, 404);
            $users = User::whereIn('id', [$actor->id, $ownerId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $users->get($actor->id);
            abort_unless($admin?->isAdministrator() && $admin->credential_version === $credentialVersion, 403);
            abort_unless($users->get($ownerId)?->role === UserRole::Mentor, 403);
            $current = MentorProfile::whereKey($profile->id)->where('user_id', $ownerId)->lockForUpdate()->firstOrFail();
            if ($current->content_version !== $expectedVersion || ($current->hidden_at !== null) === $hidden) {
                throw ValidationException::withMessages(['profile' => ReviewMentorProfile::STALE_MESSAGE]);
            }
            $message = is_string($message) ? trim($message) : null;
            Validator::make(['mentor_message' => $message, 'note' => $note], [
                'mentor_message' => [$hidden ? 'required' : 'nullable', 'string', 'max:2000'],
                'note' => ['nullable', 'string', 'max:1000'],
            ])->validate();
            $current->forceFill([
                'hidden_at' => $hidden ? now() : null, 'hidden_by' => $hidden ? $admin->id : null,
                'hide_reason' => $hidden ? $message : null, 'content_version' => $current->content_version + 1,
            ])->save();
            AdminActionLog::create([
                'actor_id' => $admin->id, 'performed_by' => $admin->id, 'target_user_id' => $current->user_id,
                'action' => $hidden ? 'mentor_hidden' : 'mentor_shown', 'reviewed_content_version' => $expectedVersion,
                'review_cycle' => $current->review_cycle, 'mentor_message' => $message, 'note' => $note, 'created_at' => now(),
            ]);

            return $current;
        });
    }
}
