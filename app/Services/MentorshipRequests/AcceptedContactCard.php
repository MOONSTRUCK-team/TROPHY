<?php

namespace App\Services\MentorshipRequests;

use App\Enums\UserRole;
use App\Models\MentorProfile;
use App\Models\MentorshipRequest;
use App\Models\StartupProfile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AcceptedContactCard
{
    public function forViewer(User $actor, int $id, int $credentialVersion): ?array
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $identity = MentorshipRequest::find($id, ['id', 'requester_id', 'mentor_profile_id', 'mentor_user_id', 'status']);
        if (! $identity || $identity->status->value !== 'accepted' || ! in_array($actor->id, [$identity->requester_id, $identity->mentor_user_id], true)) {
            return null;
        }
        try {
            return DB::transaction(function () use ($actor, $identity, $credentialVersion) {
                [$requester, $mentor, $requesterProfile, $mentorProfile, $viewer] = app(MentorshipRequestContext::class)
                    ->lock($identity->requester_id, $identity->mentor_profile_id, $actor->id, function ($requester, $mentor, $viewer) use ($credentialVersion) {
                        abort_unless($viewer?->credential_version === $credentialVersion && $requester->isActive() && $mentor->isActive(), 403);
                    });
                $record = MentorshipRequest::whereKey($identity->id)->lockForUpdate()->firstOrFail(['id', 'requester_id', 'mentor_profile_id', 'mentor_user_id', 'status']);

                return $this->fromLockedContext($viewer, $requester, $mentor, $requesterProfile, $mentorProfile, $record);
            });
        } catch (HttpException $exception) {
            if (in_array($exception->getStatusCode(), [403, 404], true)) {
                return null;
            }
            throw $exception;
        }
    }

    // Shared with SMTP delivery: caller holds current user/profile/request locks.
    // This method never consults a logged-in session and never stores a contact snapshot.
    public function fromLockedContext(User $viewer, User $requester, User $mentor, StudentProfile|StartupProfile|null $requesterProfile, MentorProfile $mentorProfile, MentorshipRequest $record): ?array
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Contact projection requires a locked transaction.');
        }
        if ($record->status->value !== 'accepted' || ! $requester->isActive() || ! $mentor->isActive()
            || ! $requester->isRequester() || $mentor->role !== UserRole::Mentor
            || $record->requester_id !== $requester->id || $record->mentor_user_id !== $mentor->id
            || $record->mentor_profile_id !== $mentorProfile->id || $mentorProfile->user_id !== $mentor->id
            || ! $requesterProfile || $requesterProfile->user_id !== $requester->id) {
            return null;
        }
        if ($viewer->id === $requester->id) {
            $counterpart = $mentor;
            $profile = $mentorProfile;
        } elseif ($viewer->id === $mentor->id) {
            $counterpart = $requester;
            $profile = $requesterProfile;
        } else {
            return null;
        }
        $phone = is_string($profile->contact_phone) && trim($profile->contact_phone) !== '' ? $profile->contact_phone : null;
        $contacts = ['contact_email' => $profile->contact_email, 'contact_phone' => $phone];
        if (Validator::make($contacts, ['contact_email' => ['required', 'string', 'email', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:50']])->fails()) {
            return null;
        }

        return ['role' => $counterpart->role->value, 'name' => $profile->full_name] + $contacts;
    }
}
