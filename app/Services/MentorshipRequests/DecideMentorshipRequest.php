<?php

namespace App\Services\MentorshipRequests;

use App\Enums\MentorshipRequestStatus;
use App\Enums\UserRole;
use App\Models\MentorshipRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class DecideMentorshipRequest
{
    public function accept(User $actor, int $id, int $credentialVersion): MentorshipRequest
    {
        return $this->decide($actor, $id, $credentialVersion, true, null);
    }

    public function decline(User $actor, int $id, int $credentialVersion, ?string $note = null): MentorshipRequest
    {
        return $this->decide($actor, $id, $credentialVersion, false, $note);
    }

    private function decide(User $actor, int $id, int $credentialVersion, bool $accept, ?string $note): MentorshipRequest
    {
        abort_unless(Auth::id() === $actor->id, 403);
        $note = $note !== null && trim($note) !== '' ? $note : null;
        Validator::make(['decline_note' => $note], ['decline_note' => ['nullable', 'string', 'max:1000']])->validate();

        try {
            return DB::transaction(function () use ($actor, $id, $credentialVersion, $accept, $note) {
                $identity = MentorshipRequest::whereKey($id)->where('mentor_user_id', $actor->id)
                    ->firstOrFail(['id', 'requester_id', 'mentor_profile_id', 'mentor_user_id']);
                [$requester, $mentor] = app(MentorshipRequestContext::class)->lock($identity->requester_id, $identity->mentor_profile_id);
                abort_unless($mentor->id === $actor->id && $mentor->isActive() && $mentor->role === UserRole::Mentor && $mentor->credential_version === $credentialVersion, 403);
                $request = MentorshipRequest::whereKey($id)->where('mentor_user_id', $mentor->id)->lockForUpdate()->firstOrFail();
                $request->expireIfDue();
                if ($request->status !== MentorshipRequestStatus::Pending) {
                    return $request;
                }
                if ($accept && (! $requester->isActive() || ! $requester->isRequester())) {
                    throw ValidationException::withMessages(['request' => 'This requester is not currently available for acceptance.']);
                }
                $request->forceFill(['status' => $accept ? 'accepted' : 'declined', 'responded_at' => now('UTC'),
                    'responded_by' => $mentor->id, 'decline_note' => $accept ? null : $note])->save();
                app(MentorshipRequestMailDelivery::class)->reserve($request, $accept ? 'accepted' : 'declined');

                return $request;
            });
        } catch (QueryException) {
            throw new \RuntimeException('Mentorship request decision could not be saved.');
        }
    }
}
