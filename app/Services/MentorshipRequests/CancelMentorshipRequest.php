<?php

namespace App\Services\MentorshipRequests;

use App\Enums\MentorshipRequestStatus;
use App\Models\MentorshipRequest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CancelMentorshipRequest
{
    public function execute(User $actor, int $id, int $credentialVersion): MentorshipRequest
    {
        abort_unless(Auth::id() === $actor->id, 403);

        return DB::transaction(function () use ($actor, $id, $credentialVersion) {
            // Authorize the binding before loading the private message.
            $identity = MentorshipRequest::whereKey($id)->where('requester_id', $actor->id)
                ->firstOrFail(['id', 'requester_id', 'mentor_profile_id', 'mentor_user_id']);
            [$requester, $mentor] = app(MentorshipRequestContext::class)->lock($identity->requester_id, $identity->mentor_profile_id);
            abort_unless($requester->isActive() && $requester->isRequester() && $requester->credential_version === $credentialVersion, 403);
            abort_unless($mentor->id === $identity->mentor_user_id, 404);
            $request = MentorshipRequest::whereKey($id)->where('requester_id', $requester->id)->lockForUpdate()->firstOrFail();
            $request->expireIfDue();
            if ($request->status === MentorshipRequestStatus::Pending) {
                $request->forceFill(['status' => 'cancelled', 'cancelled_at' => now('UTC'), 'cancelled_by' => $requester->id])->save();
            }

            return $request;
        });
    }
}
